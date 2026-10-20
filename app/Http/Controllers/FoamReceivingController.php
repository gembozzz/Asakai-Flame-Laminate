<?php

namespace App\Http\Controllers;

use App\Exports\FoamReceivingExport;
use App\Models\FoamReceiving;
use App\Models\ItemMaster;
use App\Models\WarehouseFoam;
use App\Services\WarehouseFoamStockService;
use App\Support\PdfReport;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FoamReceivingController extends Controller
{
    private const DUPLICATE_MESSAGE = 'Barcode ini sudah pernah di-receiving';
    private const INVALID_BARCODE_FORMAT_MESSAGE = 'Format barcode tidak valid. Barcode harus terdiri dari 8 segmen yang dipisahkan tanda "|".';

    public function index(): View
    {
        return view('foam-receiving.index');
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
        $barcode = $request->input('barcode');
        if (! is_string($barcode)) {
            return response()->json(['message' => self::INVALID_BARCODE_FORMAT_MESSAGE], 422);
        }

        $barcode = trim($barcode);
        $segments = explode('|', $barcode);
        if (count($segments) !== 8) {
            return response()->json(['message' => self::INVALID_BARCODE_FORMAT_MESSAGE], 422);
        }

        $lotLooper = trim($segments[1]);
        if ($lotLooper === '') {
            return response()->json(['message' => 'Lot looper tidak valid'], 422);
        }

        $foamCode = strtoupper(trim($segments[2]));
        if ($foamCode === '') {
            return response()->json(['message' => 'Foam code tidak valid'], 422);
        }

        $quantity = trim($segments[3]);
        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            return response()->json(['message' => 'Qty foam tidak valid'], 422);
        }

        $lotFoaming = trim($segments[7]);
        if ($lotFoaming === '') {
            return response()->json(['message' => 'Lot foaming tidak valid'], 422);
        }

        if (FoamReceiving::query()->where('barcode_raw', $barcode)->exists()) {
            return response()->json(['message' => self::DUPLICATE_MESSAGE], 422);
        }

        try {
            $receiving = DB::transaction(function () use ($request, $barcode, $foamCode, $lotLooper, $lotFoaming, $quantity, $segments): FoamReceiving {
                $typeFoam = ItemMaster::query()
                    ->whereRaw('UPPER(TRIM(foam_code)) = ?', [$foamCode])
                    ->whereNotNull('foam')
                    ->whereRaw("TRIM(foam) <> ''")
                    ->orderBy('id_barang')
                    ->value('foam');
                $receivedAt = now();
                $receivingDate = $receivedAt->copy()->timezone('Asia/Jakarta')->toDateString();

                $receiving = FoamReceiving::query()->create([
                    'barcode_raw' => $barcode,
                    'foam_code' => $foamCode,
                    'lot_looper' => $lotLooper,
                    'type_foam' => $typeFoam,
                    'roll' => 1,
                    'qty_foam' => $quantity,
                    'size_foam' => $segments[5],
                    'lot_foaming' => $lotFoaming,
                    'receiving_date' => $receivingDate,
                    'received_by' => $request->user()->getAuthIdentifier(),
                    'received_at' => $receivedAt,
                ]);

                $warehouseFoam = new WarehouseFoam([
                    'foam_receiving_id' => $receiving->id,
                    'foam_code' => $receiving->foam_code,
                    'lot_looper' => $receiving->lot_looper,
                    'lot_foaming' => $receiving->lot_foaming,
                    'type_foam' => $receiving->type_foam,
                    'size_foam' => $receiving->size_foam,
                    'qty' => $receiving->qty_foam,
                    'received_at' => $receiving->received_at,
                    'created_by' => $request->user()->getAuthIdentifier(),
                ]);
                $warehouseFoam->setRemainingQuantity($receiving->qty_foam);
                $warehouseFoam->save();
                app(WarehouseFoamStockService::class)->recordInbound(
                    $warehouseFoam,
                    $request->user()->getAuthIdentifier(),
                );

                return $receiving;
            });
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
            'message' => $receiving->type_foam
                ? 'Foam receiving berhasil disimpan'
                : 'Foam code tidak ditemukan di master, type foam kosong',
            'warning' => $receiving->type_foam === null,
            'group' => [
                'date' => $date,
                'count' => (int) $summary->count,
                'roll_total' => (int) $summary->roll_total,
                'total_qty' => (float) $summary->total_qty,
            ],
            'item' => $this->serializeItem($receiving),
        ], 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $result = DB::transaction(function () use ($id): array {
            $receiving = FoamReceiving::query()->lockForUpdate()->findOrFail($id);
            $warehouseFoam = WarehouseFoam::query()
                ->where('foam_receiving_id', $receiving->id)
                ->lockForUpdate()
                ->first();

            if ($warehouseFoam && (
                $warehouseFoam->movements()->exists()
                || $warehouseFoam->status === WarehouseFoam::STATUS_ISSUED
                || (float) $warehouseFoam->qty_remaining < (float) $warehouseFoam->qty
            )) {
                return [
                    'blocked' => true,
                    'date' => null,
                ];
            }

            $date = $receiving->receiving_date->toDateString();
            if ($warehouseFoam) {
                return [
                    'blocked' => true,
                    'date' => null,
                ];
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
                'Total roll' => array_sum(array_column($rows, 4)),
                'Total qty foam' => array_sum(array_column($rows, 5)),
            ],
        ], 'Laporan Foam Receiving');
    }

    private function serializeItem(FoamReceiving $item): array
    {
        return [
            'id' => $item->id,
            'foam_code' => $item->foam_code,
            'lot_looper' => $item->lot_looper,
            'type_foam' => $item->type_foam,
            'roll' => $item->roll,
            'qty_foam' => $item->qty_foam,
            'size_foam' => $item->size_foam,
            'lot_foaming' => $item->lot_foaming,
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
