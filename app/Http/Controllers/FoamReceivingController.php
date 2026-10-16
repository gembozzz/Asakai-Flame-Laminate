<?php

namespace App\Http\Controllers;

use App\Exports\FoamReceivingExport;
use App\Models\FoamReceiving;
use App\Models\ItemMaster;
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
            return response()->json(['message' => 'Format barcode tidak valid'], 422);
        }

        $barcode = trim($barcode);
        $segments = explode('|', $barcode);
        if (count($segments) !== 8) {
            return response()->json(['message' => 'Format barcode tidak valid'], 422);
        }

        $foamCode = strtoupper(trim($segments[2]));
        if ($foamCode === '') {
            return response()->json(['message' => 'Foam code tidak valid'], 422);
        }

        $quantity = trim($segments[3]);
        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            return response()->json(['message' => 'Qty foam tidak valid'], 422);
        }

        $lotProduction = $segments[7];
        if (trim($lotProduction) === '') {
            return response()->json(['message' => 'Lot production tidak valid'], 422);
        }

        if (FoamReceiving::query()->where('barcode_raw', $barcode)->exists()) {
            return response()->json(['message' => self::DUPLICATE_MESSAGE], 422);
        }

        try {
            $receiving = DB::transaction(function () use ($request, $barcode, $foamCode, $quantity, $segments): FoamReceiving {
                $typeFoam = ItemMaster::query()
                    ->whereRaw('UPPER(TRIM(foam_code)) = ?', [$foamCode])
                    ->whereNotNull('foam')
                    ->whereRaw("TRIM(foam) <> ''")
                    ->orderBy('id_barang')
                    ->value('foam');
                $receivedAt = now();
                $receivingDate = $receivedAt->copy()->timezone('Asia/Jakarta')->toDateString();

                return FoamReceiving::query()->create([
                    'barcode_raw' => $barcode,
                    'foam_code' => $foamCode,
                    'type_foam' => $typeFoam,
                    'roll' => 1,
                    'qty_foam' => $quantity,
                    'size_foam' => $segments[5],
                    'lot_production' => $segments[7],
                    'receiving_date' => $receivingDate,
                    'received_by' => $request->user()->getAuthIdentifier(),
                    'received_at' => $receivedAt,
                ]);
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
        $receiving = FoamReceiving::query()->findOrFail($id);
        $date = $receiving->receiving_date->toDateString();
        $receiving->delete();

        return response()->json([
            'message' => 'Data receiving berhasil dihapus',
            'id' => $id,
            'date' => $date,
        ]);
    }

    public function export(string $date): BinaryFileResponse
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ||
            ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            abort(404);
        }

        return Excel::download(new FoamReceivingExport($date), "foam-receiving-{$date}.xlsx");
    }

    private function serializeItem(FoamReceiving $item): array
    {
        return [
            'id' => $item->id,
            'foam_code' => $item->foam_code,
            'type_foam' => $item->type_foam,
            'roll' => $item->roll,
            'qty_foam' => $item->qty_foam,
            'size_foam' => $item->size_foam,
            'lot_production' => $item->lot_production,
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
