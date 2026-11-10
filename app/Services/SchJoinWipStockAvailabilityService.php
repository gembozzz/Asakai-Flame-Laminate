<?php

namespace App\Services;

use App\Support\ScheduleNumberFormatter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchJoinWipStockAvailabilityService
{
    public function calculate(Collection $rows): array
    {
        $this->refreshActualsFromHistory($rows);

        $codes = $rows->pluck('wip_code')
            ->map(fn ($code): string => mb_strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values();
        $stockByCode = $codes->isEmpty()
            ? collect()
            : DB::table('warehouse_wips')
                ->where('status', 'in_stock')
                ->where('status', '!=', 'cancelled')
                ->where('qty_remaining', '>', 0)
                ->whereIn(DB::raw('UPPER(TRIM(wip_code))'), $codes->all())
                ->selectRaw('UPPER(TRIM(wip_code)) as normalized_code')
                ->selectRaw('SUM(qty_remaining) as available_meter')
                ->selectRaw('COUNT(*) as available_rolls')
                ->groupByRaw('UPPER(TRIM(wip_code))')
                ->get()
                ->keyBy('normalized_code');

        $previousDemand = [];
        $indicators = [];
        $sortedRows = $rows->sort(function ($left, $right): int {
            $dateCompare = strcmp((string) $left->tanggal, (string) $right->tanggal);
            if ($dateCompare !== 0) {
                return $dateCompare;
            }

            $shiftCompare = strcmp((string) ($left->shift ?? ''), (string) ($right->shift ?? ''));
            if ($shiftCompare !== 0) {
                return $shiftCompare;
            }

            return (int) $left->no_urut <=> (int) $right->no_urut;
        });

        foreach ($sortedRows as $row) {
            $code = mb_strtoupper(trim((string) $row->wip_code));
            $meter = (float) ($row->meter ?? 0);
            $actualMeter = (float) ($row->actual_meter ?? 0);
            $remainingNeed = max($meter - $actualMeter, 0);
            $complete = $meter > 0 && $actualMeter >= $meter;
            $stock = $stockByCode->get($code);
            $available = (float) ($stock->available_meter ?? 0);
            $rolls = (int) ($stock->available_rolls ?? 0);
            $previous = (float) ($previousDemand[$code] ?? 0);
            $availableForRow = max($available - $previous, 0);
            $shortage = max($remainingNeed - $availableForRow, 0);

            if ($code !== '' && ! $complete) {
                $previousDemand[$code] = $previous + $remainingNeed;
            }

            $indicators[$row->id] = [
                'available_meter' => $available,
                'available_display' => $rolls.' roll / '.$this->format($available).' m',
                'remaining_need' => $remainingNeed,
                'previous_need' => $previous,
                'available_for_row' => $availableForRow,
                'shortage' => $shortage,
                'display' => $code === ''
                    ? null
                    : ($shortage > 0
                        ? 'Kurang '.ScheduleNumberFormatter::format($shortage).' m'
                        : ($available > 0 ? ScheduleNumberFormatter::format($available) : null)),
                'display_order' => $shortage > 0 ? -$shortage : ($available > 0 ? $available : null),
                'balance' => $code === ''
                    ? null
                    : ScheduleNumberFormatter::balance($availableForRow, $remainingNeed),
                'available_rolls' => $rolls,
                'complete' => $complete,
                'status' => $complete
                    ? '-'
                    : ($code === ''
                        ? 'WIP belum diisi'
                        : ($available <= 0
                            ? 'Belum ada stok'
                            : ($shortage > 0 ? 'Kurang '.$this->format($shortage).' m' : 'Cukup'))),
                'state' => $complete ? 'complete' : ($code === '' ? 'empty' : ($shortage > 0 ? 'shortage' : 'enough')),
                'tooltip' => 'Stok tersedia: '.$this->format($available).' m; sisa kebutuhan: '.$this->format($remainingNeed)
                    .' m; kebutuhan baris sebelumnya: '.$this->format($previous).' m; roll tersedia: '.$rolls,
            ];
        }

        return $indicators;
    }

    private function refreshActualsFromHistory(Collection $rows): void
    {
        if (! Schema::hasTable('join_wip_entries') || ! Schema::hasColumn('join_wip_entries', 'product_uid')) {
            return;
        }

        $uids = $rows->flatMap(fn ($row): array => data_get($row, 'presentation_product_uids')
                ?? (data_get($row, 'product_uid') ? [data_get($row, 'product_uid')] : []))
            ->filter()
            ->unique()
            ->values();
        if ($uids->isEmpty()) {
            return;
        }

        $actuals = DB::table('join_wip_entries')
            ->whereIn('product_uid', $uids)
            ->select('product_uid')
            ->selectRaw('COUNT(*) as entry_count')
            ->selectRaw('SUM(CASE WHEN canceled_at IS NULL THEN actual_meter ELSE 0 END) as actual_meter')
            ->groupBy('product_uid')
            ->get()
            ->keyBy('product_uid');

        foreach ($rows as $row) {
            $sourceUids = data_get($row, 'presentation_product_uids')
                ?? (data_get($row, 'product_uid') ? [data_get($row, 'product_uid')] : []);
            if ($sourceUids === []) {
                continue;
            }

            $matchingEntries = collect($sourceUids)->map(fn ($uid) => $actuals->get($uid))->filter();
            if ($matchingEntries->isEmpty()) {
                continue;
            }
            $actual = (float) $matchingEntries->sum('actual_meter');
            if (method_exists($row, 'setAttribute')) {
                $row->setAttribute('actual_meter', round($actual, 2));
            } else {
                $row->actual_meter = round($actual, 2);
            }
        }
    }

    private function format(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
    }
}
