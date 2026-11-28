<?php

namespace App\Http\Controllers;

use App\Events\MaketoryScanned;
use App\Exports\MaketoryScanExport;
use App\Models\JoinFabricScan;
use App\Models\MaketoryScan;
use App\Services\MaketoryRecordsService;
use App\Services\MaketoryStatsService;
use App\Support\JoinFabricScanType;
use App\Support\MaketoryShift;
use App\Support\ProductionRealtimeNotifier;
use App\ValueObjects\JoinFabricBarcode;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class MaketoryController extends Controller
{
    public function __construct(
        private readonly MaketoryStatsService $statsService,
        private readonly MaketoryRecordsService $recordsService,
        private readonly MaketoryShift $shiftResolver,
    ) {}

    public function index(): View
    {
        $stats = $this->statsService->today();

        return view('production.maketory', [
            'stats' => $stats,
            'maxProductionDate' => $stats['production_date'],
            'activeShift' => $this->shiftResolver->active(),
            'realtimeEnabled' => config('broadcasting.default') === 'reverb',
        ]);
    }

    public function records(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scan_date' => ['required', 'date_format:Y-m-d'],
        ]);
        $date = $this->selectedDate($validated['scan_date']);
        $stats = $this->statsService->forDate($date);
        $records = $this->recordsService->latest($date, null, $stats['scan_count']);

        return response()->json([
            ...$stats,
            ...$records,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'scan_date' => ['required', 'date_format:Y-m-d'],
            'shift' => ['nullable', 'string', 'in:all,'.implode(',', array_keys($this->shiftResolver->definitions()))],
        ]);
        $date = $this->selectedDate($validated['scan_date']);
        $shift = $validated['shift'] ?? 'all';

        return Excel::download(
            new MaketoryScanExport($date, $shift),
            'maketory-'.$date->toDateString().'-'.$shift.'.xlsx',
        );
    }

    public function stats(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scan_date' => ['required', 'date_format:Y-m-d'],
        ]);
        $date = $this->selectedDate($validated['scan_date']);

        return response()->json($this->statsService->forDate($date));
    }

    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'barcode' => ['required', 'string', 'max:2000'],
            'scan_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $rawBarcode = $this->rawBarcode($request, $validated['barcode']);
        if (mb_strlen($rawBarcode) > 2000) {
            throw ValidationException::withMessages(['barcode' => 'QR tidak boleh melebihi 2000 karakter.']);
        }
        $parsed = JoinFabricBarcode::parseFabricQr($rawBarcode);
        $productionDate = $this->selectedDate($validated['scan_date'] ?? null);

        try {
            $scan = DB::transaction(function () use ($parsed, $productionDate, $rawBarcode, $request): MaketoryScan {
                if (! $this->hasActiveJoinScan($parsed, $productionDate)) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Label belum discan di Join Fabric untuk tanggal schedule yang dipilih.',
                    ]);
                }

                return MaketoryScan::query()->create([
                    'scan_date' => $productionDate->toDateString(),
                    'fabric_id' => $parsed->idBarang,
                    'lot' => $parsed->lotFabric,
                    'qty' => $parsed->quantity,
                    'unit' => null,
                    'raw_code' => $rawBarcode,
                    'scanned_by' => $request->user()->getKey(),
                    'scanned_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            if (! $this->isDuplicateScan($exception)) {
                throw $exception;
            }

            $message = $productionDate->toDateString() === $this->statsService->productionDate()->toDateString()
                ? 'Label sudah discan hari ini'
                : 'Label sudah discan pada tanggal produksi ini';

            return response()->json([
                'message' => $message,
                'errors' => ['barcode' => [$message]],
            ], 422);
        }

        $stats = $this->statsService->forDate($productionDate);
        $lastScan = [
            'id' => (int) $scan->getKey(),
            'fabric_id' => $scan->fabric_id,
            'lot' => $scan->lot,
            'qty' => (float) $scan->qty,
            'unit' => $scan->unit,
        ];
        $record = $this->recordsService->presentScan($scan, $stats['scan_count']);

        try {
            event(new MaketoryScanned($stats, $lastScan));
        } catch (Throwable $exception) {
            Log::warning('Maketory scan was saved, but its broadcast failed.', [
                'exception_class' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }
        ProductionRealtimeNotifier::dispatchAfterCommit($productionDate->toDateString(), 'scan');

        return response()->json([
            ...$stats,
            'last_scan' => $lastScan,
            'record' => $record,
        ]);
    }

    private function isDuplicateScan(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $message = strtolower($exception->getMessage());

        return in_array($sqlState, ['23000', '23505'], true)
            && str_contains($message, 'maketory_scans');
    }

    private function rawBarcode(Request $request, string $validatedBarcode): string
    {
        if (! $request->isJson()) {
            return $validatedBarcode;
        }

        $payload = json_decode($request->getContent(), true);
        $rawBarcode = is_array($payload) ? ($payload['barcode'] ?? null) : null;

        return is_string($rawBarcode) ? $rawBarcode : $validatedBarcode;
    }

    private function selectedDate(?string $date): CarbonImmutable
    {
        $today = $this->statsService->productionDate();
        if ($date === null || $date === '') {
            return $today;
        }

        $selectedDate = CarbonImmutable::parse($date, (string) config('maketory.timezone', 'Asia/Jakarta'))
            ->startOfDay();
        if ($selectedDate->greaterThan($today)) {
            throw ValidationException::withMessages([
                'scan_date' => 'Tanggal schedule tidak boleh di masa depan.',
            ]);
        }

        return $selectedDate;
    }

    private function hasActiveJoinScan(JoinFabricBarcode $barcode, CarbonImmutable $productionDate): bool
    {
        return JoinFabricScan::query()
            ->whereNull('canceled_at')
            ->where('scan_type', JoinFabricScanType::REGULAR)
            ->countedAsFinishedGood()
            ->where('id_barang', $barcode->idBarang)
            ->where('lot_fabric', $barcode->lotFabric)
            ->where('qty_fabric', $barcode->quantity)
            ->where(function ($query) use ($productionDate): void {
                $query->whereHas('scheduleProduct.header', fn ($header) => $header
                    ->whereDate('schedule_date', $productionDate->toDateString()))
                    ->orWhereHas('repairHeader', fn ($header) => $header
                        ->whereDate('schedule_date', $productionDate->toDateString()));
            })
            ->lockForUpdate()
            ->exists();
    }
}
