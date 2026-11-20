<?php

namespace App\Services;

use App\Models\ItemMaster;
use App\Models\MaketoryScan;
use App\Support\MaketoryShift;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MaketoryRecordsService
{
    public function __construct(private readonly MaketoryShift $shiftResolver) {}

    /**
     * @return array{records: list<array<string, mixed>>}
     */
    public function latest(CarbonImmutable $date, ?string $shift, int $totalCount, int $limit = 100): array
    {
        $query = $this->query($date, $shift);
        $scans = $query
            ->orderByDesc('scanned_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return [
            'records' => $scans
                ->values()
                ->map(function (MaketoryScan $scan, int $index) use ($totalCount): array {
                    return $this->tableRecord($scan, $totalCount - $index);
                })
                ->all(),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function forExport(CarbonImmutable $date, ?string $shift): Collection
    {
        return $this->present(
            $this->query($date, $shift)
                ->orderByDesc('scanned_at')
                ->orderByDesc('id')
                ->with('scanner')
                ->get()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function presentScan(MaketoryScan $scan, int $sequenceNumber): array
    {
        return $this->tableRecord($scan, $sequenceNumber);
    }

    /**
     * @return array{id: int, sequence_number: int, raw_code: string, scanned_at: string}
     */
    private function tableRecord(MaketoryScan $scan, int $sequenceNumber): array
    {
        return [
            'id' => (int) $scan->getKey(),
            'sequence_number' => $sequenceNumber,
            'raw_code' => $scan->raw_code,
            'scanned_at' => CarbonImmutable::instance($scan->scanned_at)
                ->setTimezone((string) config('maketory.timezone', 'Asia/Jakarta'))
                ->format('H:i:s'),
        ];
    }

    /**
     * @param  Collection<int, MaketoryScan>  $scans
     * @return Collection<int, array<string, mixed>>
     */
    private function present(Collection $scans): Collection
    {
        $itemMasters = ItemMaster::query()
            ->whereIn('id_barang', $scans->pluck('fabric_id')->unique()->all())
            ->get()
            ->keyBy('id_barang');
        $timezone = (string) config('maketory.timezone', 'Asia/Jakarta');

        return $scans->map(function (MaketoryScan $scan) use ($itemMasters, $timezone): array {
            $item = $itemMasters->get($scan->fabric_id);
            $itemName = $item
                ? trim(implode(' ', array_filter([$item->model, $item->color], fn ($value): bool => filled($value))))
                : '';
            $itemSpec = $item
                ? implode(' · ', array_filter(
                    [$item->fabric_code, $item->fabric, $item->ft],
                    fn ($value): bool => filled($value),
                ))
                : '';
            $shift = $this->shiftResolver->forTimestamp(
                CarbonImmutable::instance($scan->scanned_at)->setTimezone($timezone)
            );

            return [
                'id' => (int) $scan->getKey(),
                'raw_code' => $scan->raw_code,
                'scanned_at' => CarbonImmutable::instance($scan->scanned_at)
                    ->setTimezone($timezone)
                    ->format('H:i:s'),
                'shift_key' => $shift['key'] ?? null,
                'shift_label' => $shift['label'] ?? 'Tidak diketahui',
                'fabric_id' => $scan->fabric_id,
                'lot' => $scan->lot,
                'qty' => (float) $scan->qty,
                'unit' => $scan->unit ?: 'M',
                'operator' => $scan->scanner?->name ?? '—',
                'item_name' => $itemName !== '' ? $itemName : 'Item #'.$scan->fabric_id,
                'item_spec' => $itemSpec,
                'status' => 'Valid',
            ];
        });
    }

    /**
     * @return Builder<MaketoryScan>
     */
    private function query(CarbonImmutable $date, ?string $shift): Builder
    {
        return $this->shiftResolver->filter(
            MaketoryScan::query()->whereDate('scan_date', $date->toDateString()),
            $shift,
        );
    }
}
