<?php

namespace App\Console\Commands;

use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Services\SchJoinWipSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MergeSchProdSplitRows extends Command
{
    protected $signature = 'sch-prod:merge-split-rows {--dry-run : Laporkan perubahan tanpa menyimpan data}';

    protected $description = 'Gabungkan baris produk lama yang terduplikasi karena terpotong jeda.';

    public function handle(SchJoinWipSyncService $joinWipSync): int
    {
        $reports = [];

        SchProdHeader::query()
            ->with(['items' => fn ($query) => $query->products()->with(['joinWip', 'segments'])->orderBy('no_urut')])
            ->chunkById(100, function ($headers) use ($joinWipSync, &$reports): void {
                foreach ($headers as $header) {
                    $before = (float) $header->items->sum('meter');
                    $candidates = $this->mergeGroups($header->items);
                    $groups = $candidates['mergeable'];
                    $mergedGroups = 0;
                    $skippedGroups = $candidates['ambiguous']->count();
                    $proposedTotal = $before;

                    foreach ($candidates['ambiguous'] as $group) {
                        $this->warn("Ambigu: {$header->prod_id}, produk ".$group->first()->id_barang
                            .' ('.$group->count().' baris); waktu tidak membentuk pemotongan jeda yang pasti.');
                    }

                    foreach ($groups as $group) {
                        if ($group->contains(fn (SchProd $row): bool => $this->hasActivity($row, $joinWipSync))
                            || $group->contains(fn (SchProd $row): bool => $row->segments->isNotEmpty())) {
                            $skippedGroups++;
                            $this->warn("Ambigu: {$header->prod_id}, produk ".$group->first()->id_barang
                                .' ('.$group->count().' baris); ada aktivitas atau segmen tersimpan, tidak digabung.');

                            continue;
                        }

                        $mergedGroups++;
                        $duplicateCount = $group->count() - 1;
                        $proposedTotal -= (float) $group->first()->meter * $duplicateCount;

                        if (! $this->option('dry-run')) {
                            DB::transaction(function () use ($group, $joinWipSync): void {
                                $this->mergeGroup($group, $joinWipSync);
                            });
                        }
                    }

                    if (! $this->option('dry-run') && $mergedGroups > 0) {
                        $this->renumberProducts($header, $joinWipSync);
                    }

                    $after = $this->option('dry-run')
                        ? round($proposedTotal, 2)
                        : (float) SchProd::query()->products()->where('schprod_id', $header->prod_id)->sum('meter');
                    $reports[] = [
                        $header->prod_id,
                        number_format($before, 2, '.', ''),
                        number_format($after, 2, '.', ''),
                        $mergedGroups,
                        $skippedGroups,
                    ];
                }
            });

        $this->table(['Jadwal', 'Meter sebelum', 'Meter sesudah', 'Grup digabung', 'Grup dilaporkan'], $reports);
        $this->info($this->option('dry-run') ? 'Simulasi selesai; tidak ada data yang diubah.' : 'Penggabungan selesai.');

        return self::SUCCESS;
    }

    private function mergeGroups(Collection $rows): array
    {
        $fields = [
            'id_barang', 'no_setting', 'customer', 'model', 'fabric_code', 'fabric', 'color', 'ft',
            'foam', 'size_foam', 'tricot', 'wip_code', 'foam_code', 'foam_alt', 'scrim_code',
            'qty_roll', 'speed', 'meter', 'roll', 'remark',
        ];

        $mergeable = collect();
        $ambiguous = collect();

        foreach ($rows->groupBy(fn (SchProd $row): string => json_encode(
                collect($fields)->mapWithKeys(fn (string $field): array => [$field => $row->{$field}])->all(),
                JSON_THROW_ON_ERROR,
            )) as $sameSnapshot) {
            $chains = collect();
            $chain = collect();
            $coveredIds = [];

            foreach ($sameSnapshot->sortBy('no_urut')->values() as $row) {
                if ($chain->isNotEmpty() && ! $this->isSplitAtPause($chain->last(), $row)) {
                    if ($chain->count() > 1) {
                        $chains->push($chain);
                        $coveredIds = [...$coveredIds, ...$chain->pluck('id')->all()];
                    }
                    $chain = collect();
                }

                $chain->push($row);
            }

            if ($chain->count() > 1) {
                $chains->push($chain);
                $coveredIds = [...$coveredIds, ...$chain->pluck('id')->all()];
            }

            $mergeable = $mergeable->concat($chains->all());
            if ($sameSnapshot->count() > 1) {
                $unmatched = $sameSnapshot->reject(fn (SchProd $row): bool => in_array($row->id, $coveredIds, true));
                if ($unmatched->isNotEmpty()) {
                    $ambiguous->push($unmatched->values());
                }
            }
        }

        return [
            'mergeable' => $mergeable->values(),
            'ambiguous' => $ambiguous->values(),
        ];
    }

    private function isSplitAtPause(SchProd $first, SchProd $second): bool
    {
        if ((int) $second->no_urut !== (int) $first->no_urut + 1 || ! $first->finish_time || ! $second->start_time) {
            return false;
        }

        $firstFinish = substr((string) $first->finish_time, 0, 5);
        $secondStart = substr((string) $second->start_time, 0, 5);
        $pauses = collect(config('sch_prod.pauses'))
            ->filter(fn (array $pause): bool => ! ($pause['always'] ?? false))
            ->values();

        foreach ($pauses as $startIndex => $pause) {
            if ($pause['start'] !== $firstFinish) {
                continue;
            }

            $end = $pause['end'];
            for ($index = $startIndex + 1; $index < $pauses->count(); $index++) {
                if ($pauses[$index]['start'] !== $end) {
                    break;
                }
                $end = $pauses[$index]['end'];
            }

            if ($end === $secondStart) {
                return true;
            }
        }

        return false;
    }

    private function hasActivity(SchProd $row, SchJoinWipSyncService $joinWipSync): bool
    {
        if ((float) $row->actual_meter > 0 || (int) $row->actual_roll > 0) {
            return true;
        }

        return $row->joinWip ? $joinWipSync->hasActivity($row->joinWip) : false;
    }

    private function mergeGroup(Collection $group, SchJoinWipSyncService $joinWipSync): void
    {
        $group = $group->sortBy('no_urut')->values();
        $parent = SchProd::query()->lockForUpdate()->findOrFail($group->first()->id);
        $durationTotal = $group->sum(fn (SchProd $row): int => $this->duration($row));
        $totalMeter = $parent->meter === null ? null : (float) $parent->meter;
        $totalRoll = $parent->roll === null ? null : (int) $parent->roll;
        $remainingMeter = $parent->meter === null ? null : (float) $parent->meter;
        $remainingRoll = $parent->roll === null ? null : (int) $parent->roll;
        $quantity = is_numeric($parent->qty_roll) && (float) $parent->qty_roll > 0 ? (float) $parent->qty_roll : null;

        foreach ($group as $index => $source) {
            $last = $index === $group->count() - 1;
            $duration = $this->duration($source);
            $roll = $remainingRoll === null
                ? null
                : ($last ? $remainingRoll : min($remainingRoll, (int) round(($duration / $durationTotal) * $totalRoll)));
            if (! $last && $quantity !== null && $remainingMeter !== null) {
                $roll = min($roll ?? 0, (int) floor(max($remainingMeter, 0) / $quantity));
            }
            $meter = $last
                ? $remainingMeter
                : ($quantity !== null && $roll !== null && $remainingMeter !== null
                    ? round($roll * $quantity, 2)
                    : ($remainingMeter === null ? null : round(($duration / $durationTotal) * $totalMeter, 2)));
            $parent->segments()->create([
                'seq' => $index + 1,
                'start_time' => $source->start_time,
                'finish_time' => $source->finish_time,
                'meter' => $meter,
                'roll' => $roll,
            ]);
            if ($remainingMeter !== null && $meter !== null) {
                $remainingMeter = round($remainingMeter - $meter, 2);
            }
            if ($remainingRoll !== null && $roll !== null) {
                $remainingRoll -= $roll;
            }
        }

        $parent->start_time = $group->first()->start_time;
        $parent->finish_time = $group->last()->finish_time;
        $parent->time_status = 'scheduled';
        $parent->save();
        $joinWipSync->sync($parent);

        foreach ($group->slice(1) as $duplicate) {
            $duplicate = SchProd::query()->lockForUpdate()->findOrFail($duplicate->id);
            $joinWipSync->deleteForProductionRow($duplicate);
            DB::table('sch_prod_segments')->where('sch_prod_id', $duplicate->id)->delete();
            $duplicate->delete();
        }
    }

    private function duration(SchProd $row): int
    {
        $start = $this->minute(substr((string) $row->start_time, 0, 5));
        $finish = $this->minute(substr((string) $row->finish_time, 0, 5));

        return max($finish - $start, 1);
    }

    private function minute(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute;
    }

    private function renumberProducts(SchProdHeader $header, SchJoinWipSyncService $joinWipSync): void
    {
        $products = SchProd::query()->products()->where('schprod_id', $header->prod_id)->orderBy('start_time')->get();
        foreach ($products as $index => $product) {
            $product->no_urut = $index + 1;
            $product->save();
            if ($product->joinWip) {
                $product->joinWip->no_urut = $index + 1;
                $product->joinWip->save();
            }
        }
    }
}
