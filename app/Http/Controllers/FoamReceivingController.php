<?php

namespace App\Http\Controllers;

use App\Exports\FoamReceivingExport;
use App\Models\FoamReceiving;
use App\Models\ItemMaster;
use App\Models\WarehouseFoam;
use App\Services\FoamReceivingService;
use App\Services\ReceivingNumberGenerator;
use App\Services\WarehouseFoamStockService;
use App\Support\PdfReport;
use App\ValueObjects\FoamReceivingBarcode;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FoamReceivingController extends Controller
{
    private const DUPLICATE_MESSAGE = 'Barcode ini sudah pernah di-receiving';

    public function index(): View
    {
        return view('foam-receiving.index', [
            'nextReceivingNo' => app(ReceivingNumberGenerator::class)->peekFoam(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = (int) ($validated['page'] ?? 1);
        $dateQuery = FoamReceiving::query()
            ->select('receiving_date')
            ->distinct()
            ->orderByDesc('receiving_date');

        if (isset($validated['start_date'], $validated['end_date'])) {
            $dateQuery
                ->whereDate('receiving_date', '>=', $validated['start_date'])
                ->whereDate('receiving_date', '<=', $validated['end_date']);
        } elseif (isset($validated['start_date'])) {
            $dateQuery->whereDate('receiving_date', $validated['start_date']);
        } elseif (isset($validated['end_date'])) {
            $dateQuery->whereDate('receiving_date', $validated['end_date']);
        }

        $totalDates = (clone $dateQuery)->count('receiving_date');
        $dates = $dateQuery
            ->offset(($page - 1) * 7)
            ->limit(7)
            ->pluck('receiving_date')
            ->map(fn ($date): string => Carbon::parse((string) $date)->toDateString())
            ->all();

        $itemsByDate = FoamReceiving::query()
            ->with('receivedBy:id,name')
            ->whereIn(DB::raw('DATE(receiving_date)'), $dates)
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (FoamReceiving $item): string => $item->receiving_date->toDateString());

        $groups = collect($dates)
            ->map(function (string $date) use ($itemsByDate): array {
                $items = $itemsByDate->get($date, collect());

                return [
                    'date' => $date,
                    'count' => $items->count(),
                    'roll_total' => (int) $items->sum(fn (FoamReceiving $item): int => (int) $item->roll),
                    'total_qty' => (float) $items->sum(fn (FoamReceiving $item): float => (float) $item->qty_foam),
                    'items' => $items->map(fn (FoamReceiving $item): array => $this->serializeItem($item))->values(),
                ];
            })
            ->values();

        return response()->json([
            'dates' => $groups,
            'page' => $page,
            'has_more' => $page * 7 < $totalDates,
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'batch_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $barcode = $request->input('barcode');
        if (! is_string($barcode)) {
            return response()->json(['message' => 'Format barcode tidak valid.'], 422);
        }

        try {
            $barcode = FoamReceivingBarcode::parse($barcode);
            $itemMasters = ItemMaster::query()
                ->whereRaw('UPPER(TRIM(foam_code)) = ?', [$barcode->foamCode])
                ->whereNotNull('foam')
                ->whereRaw("TRIM(foam) <> ''")
                ->orderBy('id_barang')
                ->get();
            $itemMaster = $barcode->matchingItemMaster($itemMasters);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first(),
            ], 422);
        }

        if (FoamReceiving::query()->where('barcode_raw', $barcode->raw)->exists()) {
            return response()->json(['message' => self::DUPLICATE_MESSAGE], 422);
        }

        try {
            $receiving = app(FoamReceivingService::class)->receive(
                $barcode,
                $itemMaster,
                $request->user()?->getAuthIdentifier(),
                isset($validated['batch_id']) ? (int) $validated['batch_id'] : null,
            );
        } catch (QueryException $exception) {
            if ($this->isBarcodeUniqueViolation($exception)) {
                return response()->json(['message' => self::DUPLICATE_MESSAGE], 422);
            }

            throw $exception;
        }

        $receiving->load('receivedBy:id,name');
        $date = $receiving->receiving_date->toDateString();
        $summary = FoamReceiving::query()
            ->whereDate('receiving_date', $date)
            ->selectRaw('COUNT(*) as count, SUM(roll) as roll_total, SUM(qty_foam) as total_qty')
            ->first();

        return response()->json([
            'message' => 'Foam receiving berhasil disimpan',
            'warning' => false,
            'group' => [
                'date' => $date,
                'count' => (int) $summary->count,
                'roll_total' => (int) $summary->roll_total,
                'total_qty' => (float) $summary->total_qty,
            ],
            'batch' => [
                'id' => $receiving->receiving_batch_id,
                'receiving_no' => $receiving->receiving_no,
            ],
            'item' => $this->serializeItem($receiving),
        ], 201);
    }

    public function nextNumber(Request $request): JsonResponse
    {
        $batch = app(FoamReceivingService::class)->activeBatch(
            $request->user()?->getAuthIdentifier(),
        );

        return response()
            ->json([
                'receiving_no' => $batch?->receiving_no ?? app(ReceivingNumberGenerator::class)->peekFoam(),
                'batch_id' => $batch?->id,
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function completeBatch(Request $request, int $batchId): JsonResponse
    {
        app(FoamReceivingService::class)->completeBatch(
            $batchId,
            (int) $request->user()->getAuthIdentifier(),
        );

        return response()->json([
            'message' => 'Receiving Foam selesai.',
            'receiving_no' => app(ReceivingNumberGenerator::class)->peekFoam(),
            'batch_id' => null,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $result = DB::transaction(function () use ($id): array {
            $receiving = FoamReceiving::query()->lockForUpdate()->findOrFail($id);
            $warehouseFoam = WarehouseFoam::query()
                ->where('foam_receiving_id', $receiving->id)
                ->lockForUpdate()
                ->first();

            $hasOperationalMovement = $warehouseFoam
                ? $warehouseFoam->movements()->where('type', '!=', 'in')->exists()
                : false;
            $hasJoinFoamReference = $warehouseFoam
                && (
                    (Schema::hasTable('join_foam_scans') && DB::table('join_foam_scans')
                        ->where('warehouse_foam_id', $warehouseFoam->id)
                        ->exists())
                    || (Schema::hasTable('join_foam_trial_usages') && DB::table('join_foam_trial_usages')
                        ->where('warehouse_foam_id', $warehouseFoam->id)
                        ->exists())
                );

            if ($warehouseFoam && (
                $hasOperationalMovement
                || $hasJoinFoamReference
                || $warehouseFoam->status === WarehouseFoam::STATUS_ISSUED
                || abs((float) $warehouseFoam->qty_remaining - (float) $warehouseFoam->qty) > 0.000001
            )) {
                return [
                    'blocked' => true,
                    'date' => null,
                ];
            }

            $date = $receiving->receiving_date->toDateString();
            if ($warehouseFoam) {
                DB::table('warehouse_foam_movements')
                    ->where('warehouse_foam_id', $warehouseFoam->id)
                    ->delete();
                $warehouseFoam->delete();
            }
            $receiving->delete();

            return [
                'blocked' => false,
                'date' => $date,
            ];
        });

        if ($result['blocked']) {
            return response()->json([
                'message' => 'Data receiving tidak dapat dihapus karena histori pergerakan stok roll harus dipertahankan.',
            ], 422);
        }

        return response()->json([
            'message' => 'Data receiving berhasil dihapus',
            'id' => $id,
            'date' => $result['date'],
        ]);
    }

    public function export(Request $request, string $date): BinaryFileResponse|JsonResponse
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ||
            ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            abort(404);
        }

        $export = new FoamReceivingExport($date);

        if ($request->boolean('preview')) {
            return response()->json($export->preview());
        }

        return Excel::download($export, "foam-receiving-{$date}.xlsx");
    }

    public function exportPdf(string $date, PdfReport $pdf): \Symfony\Component\HttpFoundation\Response
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ||
            ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            abort(404);
        }

        $export = new FoamReceivingExport($date);
        $rows = $pdf->mappedRows($export->query(), fn (FoamReceiving $receiving): array => $export->map($receiving));

        return $pdf->stream('pdf.reports.foam-receiving', [
            'filters' => ['date' => $date],
            'rows' => $rows,
            'summary' => [
                'Jumlah data' => count($rows),
                'Total roll' => array_sum(array_column($rows, 6)),
                'Total qty foam' => array_sum(array_column($rows, 7)),
            ],
        ], 'Laporan Foam Receiving');
    }

    private function serializeItem(FoamReceiving $item): array
    {
        return [
            'id' => $item->id,
            'receiving_no' => $item->receiving_no,
            'foam_code' => $item->foam_code,
            'lot_looper' => $item->lot_looper,
            'type_foam' => $item->type_foam,
            'roll' => $item->roll,
            'qty_foam' => $item->qty_foam,
            'size_foam' => $item->size_foam,
            'lot_foaming' => $item->lot_foaming,
            'receiving_date' => $item->receiving_date->timestamp * 1000,
            'receiving_date_display' => $item->received_at->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'received_at' => $item->received_at->timestamp * 1000,
            'received_at_display' => $item->received_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            'operator' => $item->receivedBy?->name ?? '',
        ];
    }

    private function isBarcodeUniqueViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'foam_receiving.barcode_raw') ||
            str_contains($message, 'foam_receiving_barcode_raw_unique');
    }
}
