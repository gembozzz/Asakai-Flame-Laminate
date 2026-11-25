<?php

namespace App\Services;

use App\Models\FinishGoodMovement;
use App\Models\JoinFabricScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\WarehouseFinishGood;
use App\Support\JoinFabricScanType;
use App\ValueObjects\JoinFabricBarcode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class JoinFabricRepairScanService
{
    public function __construct(
        private readonly JoinFabricSlotBuilder $slotBuilder,
        private readonly JoinFabricScanService $scanService,
        private readonly JoinFabricScheduleResolver $scheduleResolver,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function check(SchProdHeader $header, string $rawBarcode): array
    {
        $this->scheduleResolver->assertLatestForUpdate($header);
        $barcode = JoinFabricBarcode::parse($rawBarcode);
        $scans = $this->matchingScans($barcode);
        if ($scans->isEmpty()) {
            return ['duplicate' => false, 'barcode' => $barcode->raw];
        }

        $source = $this->sourceScan($scans);
        $finishGood = $source === null
            ? null
            : WarehouseFinishGood::query()->where('join_fabric_id', $source->getKey())->first();
        $anomaly = $finishGood === null;
        if ($anomaly) {
            $this->logMissingFinishGood($barcode, $source);
        }

        $repairIndex = 0;
        $previousScans = $scans->map(function (JoinFabricScan $scan) use (&$repairIndex): array {
            $isRepair = $scan->remark === 'repair' || $scan->scan_type === JoinFabricScanType::REPAIR;
            if ($isRepair) {
                $repairIndex++;
            }
            $product = $scan->scheduleProduct;
            $schedule = $product?->header ?? $scan->repairHeader;

            return [
                'scan_id' => $scan->getKey(),
                'schedule' => $schedule?->prod_id ?? '-',
                'schedule_date' => $schedule?->schedule_date?->format('Y-m-d'),
                'scanned_at' => $scan->scanned_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
                'user' => $scan->user?->name ?? '-',
                'type' => $isRepair ? 'repair' : 'normal',
                'repair_seq' => $scan->repair_seq ?: ($isRepair ? $repairIndex : null),
                'canceled' => $scan->canceled_at !== null,
            ];
        })->values()->all();

        return [
            'duplicate' => true,
            'anomaly' => $anomaly,
            'message' => $anomaly ? 'Hasil Finish Good untuk label ini tidak ditemukan' : null,
            'barcode' => $barcode->raw,
            'label' => [
                'id_barang' => $barcode->idBarang,
                'lot' => $barcode->lotFabric,
                'qty' => $barcode->quantity,
            ],
            'previous_scans' => $previousScans,
            'finish_good' => $finishGood === null ? null : [
                'id' => $finishGood->getKey(),
                'fg_code' => $finishGood->fg_code,
                'qty_initial' => (float) $finishGood->qty_initial,
                'qty_remaining' => (float) $finishGood->qty_remaining,
            ],
            'repair_count' => $scans->filter(fn (JoinFabricScan $scan): bool => (
                $scan->remark === 'repair' || $scan->scan_type === JoinFabricScanType::REPAIR
            ))->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function record(
        SchProdHeader $header,
        string $rawBarcode,
        float $repairQty,
        string $repairNote,
        int $userId,
    ): array {
        return DB::transaction(function () use ($header, $rawBarcode, $repairQty, $repairNote, $userId): array {
            $header = $this->scheduleResolver->assertLatestForUpdate($header);
            $barcode = JoinFabricBarcode::parse($rawBarcode);
            if ($repairQty <= 0 || $repairQty > $barcode->quantity) {
                throw ValidationException::withMessages([
                    'repair_qty' => 'Qty repair harus lebih dari 0 dan tidak boleh melebihi qty label.',
                ]);
            }
            if (mb_strlen(trim($repairNote)) < 3) {
                throw ValidationException::withMessages([
                    'repair_note' => 'Catatan repair wajib diisi minimal 3 karakter.',
                ]);
            }

            $scans = $this->matchingScans($barcode, true);
            if ($scans->isEmpty()) {
                throw ValidationException::withMessages([
                    'barcode' => 'Label belum pernah discan. Scan ulang untuk proses normal.',
                ]);
            }

            $source = $this->sourceScan($scans);
            if ($source === null) {
                $this->logMissingFinishGood($barcode, null);
                throw ValidationException::withMessages([
                    'barcode' => 'Hasil Finish Good untuk label ini tidak ditemukan',
                ]);
            }

            $source = JoinFabricScan::query()->lockForUpdate()->findOrFail($source->getKey());
            $finishGood = WarehouseFinishGood::query()
                ->where('join_fabric_id', $source->getKey())
                ->lockForUpdate()
                ->first();
            if ($finishGood === null) {
                $this->logMissingFinishGood($barcode, $source);
                throw ValidationException::withMessages([
                    'barcode' => 'Hasil Finish Good untuk label ini tidak ditemukan',
                ]);
            }

            $products = SchProd::query()
                ->where('schprod_id', $header->prod_id)
                ->where('row_type', 'product')
                ->where('production_type', 'regular')
                ->where('id_barang', $barcode->idBarang)
                ->orderBy('no_urut')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $product = $products->first();
            if ($product === null) {
                throw ValidationException::withMessages([
                    'barcode' => 'ID barang tidak ditemukan pada schedule scan aktif.',
                ]);
            }

            $productScanQuery = JoinFabricScan::query()
                ->whereNull('canceled_at')
                ->where('scan_type', JoinFabricScanType::REGULAR);
            $productScanQuery = $product->product_uid
                ? $productScanQuery->where('product_uid', $product->product_uid)
                : $productScanQuery->where('sch_prod_id', $product->getKey());
            $slotNo = ((int) $productScanQuery->max('slot_no')) + 1;
            $activeRepairs = JoinFabricScan::query()
                ->where('repair_of_scan_id', $source->getKey())
                ->where('remark', 'repair')
                ->whereNull('canceled_at')
                ->lockForUpdate()
                ->count();
            $allRepairScans = $scans->filter(fn (JoinFabricScan $scan): bool => (
                $scan->remark === 'repair' || $scan->scan_type === JoinFabricScanType::REPAIR
            ));
            $repairSequence = max(
                $activeRepairs,
                $allRepairScans->count(),
                (int) $allRepairScans->max('repair_seq'),
            ) + 1;

            $scan = JoinFabricScan::query()->create([
                'sch_prod_id' => $product->getKey(),
                'scan_type' => JoinFabricScanType::REGULAR,
                'product_uid' => $product->product_uid,
                'product_snapshot' => app(SchProdHistoryService::class)->snapshot($product),
                'slot_no' => $slotNo,
                'id_barang' => $barcode->idBarang,
                'lot_fabric' => $barcode->lotFabric,
                'qty_fabric' => $barcode->quantity,
                'scanned_at' => now(),
                'barcode' => $barcode->raw,
                'repair_of_scan_id' => $source->getKey(),
                'remark' => 'repair',
                'repair_qty' => $repairQty,
                'repair_note' => trim($repairNote),
                'repair_seq' => $repairSequence,
                'user_id' => $userId,
            ]);

            FinishGoodMovement::query()->create([
                'finish_good_id' => $finishGood->getKey(),
                'type' => FinishGoodMovement::TYPE_REPAIR,
                'qty' => $repairQty,
                'qty_before' => $finishGood->qty_remaining,
                'qty_after' => $finishGood->qty_remaining,
                'reference_no' => 'JOIN-REPAIR-'.$scan->getKey(),
                'user_id' => $userId,
                'notes' => trim($repairNote),
                'created_at' => $scan->scanned_at,
                'repair_scan_id' => $scan->getKey(),
                'repair_origin_fg_id' => $finishGood->getKey(),
            ]);

            $this->scanService->refreshTotals($product);
            $viewModel = $this->slotBuilder->build($header);
            $updatedItems = array_values(array_filter(
                $viewModel['items'],
                fn (array $item): bool => filled($product->product_uid)
                    ? ($item['product_uid'] ?? null) === $product->product_uid
                    : (int) ($item['id'] ?? 0) === (int) $product->getKey(),
            ));

            return [
                'message' => 'Scan repair berhasil dicatat.',
                'item' => collect($updatedItems)->first(
                    fn (array $item): bool => (int) ($item['scan_id'] ?? 0) === (int) $scan->getKey(),
                ),
                'updated_items' => $updatedItems,
                'summary' => $viewModel['summary'],
                'schedule' => [
                    'prod_id' => $header->prod_id,
                    'schedule_date' => $header->schedule_date->format('Y-m-d'),
                    'shift' => $header->shift,
                    'revisi' => (int) $header->revisi,
                    'schedule_version' => (int) $header->schedule_version,
                ],
            ];
        });
    }

    private function matchingScans(JoinFabricBarcode $barcode, bool $lock = false): Collection
    {
        $candidateQuery = JoinFabricScan::query()
            ->where('scan_type', '!=', JoinFabricScanType::MANUAL)
            ->where('id_barang', $barcode->idBarang)
            ->where('qty_fabric', $barcode->quantity)
            ->whereNull('canceled_at')
            ->orderBy('scanned_at')
            ->orderBy('id')
            ->select(['id', 'lot_fabric']);
        if ($lock) {
            $candidateQuery->lockForUpdate();
        }
        $matchingIds = $candidateQuery->get()
            ->filter(fn (JoinFabricScan $scan): bool => $this->normalizeLot($scan->lot_fabric)
                === $this->normalizeLot($barcode->lotFabric))
            ->pluck('id');
        if ($matchingIds->isEmpty()) {
            return new Collection();
        }

        return JoinFabricScan::query()
            ->whereKey($matchingIds)
            ->with(['user:id,name', 'scheduleProduct.header', 'repairHeader'])
            ->orderBy('scanned_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, JoinFabricScan>  $scans
     */
    private function sourceScan(Collection $scans): ?JoinFabricScan
    {
        $source = $scans->first(fn (JoinFabricScan $scan): bool => (
            $scan->scan_type === JoinFabricScanType::REGULAR
            && $scan->remark !== 'repair'
            && $scan->repair_of_scan_id === null
        ));
        if ($source !== null) {
            return $source;
        }

        $repair = $scans->first(fn (JoinFabricScan $scan): bool => $scan->repair_of_scan_id !== null);

        return $repair?->repairSource;
    }

    private function logMissingFinishGood(JoinFabricBarcode $barcode, ?JoinFabricScan $source): void
    {
        Log::warning('Join Fabric duplicate label has no Finish Good result.', [
            'id_barang' => $barcode->idBarang,
            'lot_fabric' => $barcode->lotFabric,
            'qty_fabric' => $barcode->quantity,
            'source_scan_id' => $source?->getKey(),
        ]);
    }

    private function normalizeLot(string $lot): string
    {
        return preg_replace('/\s+/u', '', mb_strtoupper(trim($lot))) ?? '';
    }
}
