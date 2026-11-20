<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class MaketoryShift
{
    /**
     * @return array<string, array{label: string, start: string, end: string}>
     */
    public function definitions(): array
    {
        return config('maketory.shifts', []);
    }

    /**
     * @return array{key: string, label: string, start: string, end: string}|null
     */
    public function active(): ?array
    {
        return $this->forTimestamp(CarbonImmutable::now((string) config('maketory.timezone', 'Asia/Jakarta')));
    }

    /**
     * @return array{key: string, label: string, start: string, end: string}|null
     */
    public function forTimestamp(CarbonImmutable $timestamp): ?array
    {
        $time = $timestamp
            ->setTimezone((string) config('maketory.timezone', 'Asia/Jakarta'))
            ->format('H:i:s');

        foreach ($this->definitions() as $key => $shift) {
            $start = $shift['start'].':00';
            $end = $shift['end'].':00';
            $matches = $start < $end
                ? $time >= $start && $time < $end
                : $time >= $start || $time < $end;

            if ($matches) {
                return [
                    'key' => (string) $key,
                    'label' => $shift['label'],
                    'start' => $shift['start'],
                    'end' => $shift['end'],
                ];
            }
        }

        return null;
    }

    /**
     * @param  Builder<\App\Models\MaketoryScan>  $query
     * @return Builder<\App\Models\MaketoryScan>
     */
    public function filter(Builder $query, ?string $key): Builder
    {
        if ($key === null || $key === '' || $key === 'all') {
            return $query;
        }

        $shift = $this->definitions()[$key] ?? null;
        if ($shift === null) {
            return $query;
        }

        $start = $shift['start'];
        $end = $shift['end'];

        return $query->where(function (Builder $shiftQuery) use ($start, $end): void {
            if ($start < $end) {
                $shiftQuery->whereTime('scanned_at', '>=', $start)
                    ->whereTime('scanned_at', '<', $end);

                return;
            }

            $shiftQuery->whereTime('scanned_at', '>=', $start)
                ->orWhereTime('scanned_at', '<', $end);
        });
    }
}
