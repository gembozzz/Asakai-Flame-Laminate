<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseFoamExport;
use App\Models\WarehouseFoam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WarehouseFoamController extends Controller
{
    public function index(): View
    {
        return view('warehouse-foam.index');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $query = $this->filteredQuery($filters);
        $items = $query
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (WarehouseFoam $foam): array => $this->serializeFoam($foam))
            ->values();

        $inStock = WarehouseFoam::query()
            ->where('status', WarehouseFoam::STATUS_IN_STOCK);
        $issuedCount = WarehouseFoam::query()
            ->where('status', WarehouseFoam::STATUS_ISSUED)
            ->count();

        return response()->json([
            'items' => $items,
            'summary' => [
                'in_stock_rolls' => (clone $inStock)->count(),
                'in_stock_qty' => (float) (clone $inStock)->sum('qty'),
                'issued_rolls' => $issuedCount,
            ],
        ]);
    }

    public function updateLocation(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['present', 'nullable', 'string', 'max:50'],
        ]);

        $foam = DB::transaction(function () use ($id, $validated): WarehouseFoam {
            $foam = WarehouseFoam::query()->lockForUpdate()->findOrFail($id);
            $foam->location = $validated['location'];
            $foam->save();

            return $foam;
        });

        return response()->json([
            'message' => 'Lokasi berhasil diperbarui.',
            'item' => $this->serializeFoam($foam),
        ]);
    }

    public function issue(Request $request, int $id): JsonResponse
    {
        $foam = DB::transaction(function () use ($request, $id): WarehouseFoam {
            $foam = WarehouseFoam::query()->lockForUpdate()->findOrFail($id);
            if ($foam->status !== WarehouseFoam::STATUS_IN_STOCK) {
                throw ValidationException::withMessages([
                    'status' => 'Roll ini sudah dikeluarkan dari stok.',
                ]);
            }

            $foam->status = WarehouseFoam::STATUS_ISSUED;
            $foam->issued_at = now();
            $foam->issued_by = $request->user()->getAuthIdentifier();
            $foam->save();

            return $foam;
        });

        return response()->json([
            'message' => 'Roll berhasil dikeluarkan.',
            'item' => $this->serializeFoam($foam),
        ]);
    }

    public function undoIssue(int $id): JsonResponse
    {
        $foam = DB::transaction(function () use ($id): WarehouseFoam {
            $foam = WarehouseFoam::query()->lockForUpdate()->findOrFail($id);
            if ($foam->status !== WarehouseFoam::STATUS_ISSUED) {
                throw ValidationException::withMessages([
                    'status' => 'Roll ini belum berstatus issued.',
                ]);
            }

            $foam->status = WarehouseFoam::STATUS_IN_STOCK;
            $foam->issued_at = null;
            $foam->issued_by = null;
            $foam->save();

            return $foam;
        });

        return response()->json([
            'message' => 'Roll berhasil dikembalikan ke stok.',
            'item' => $this->serializeFoam($foam),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filters = $this->validatedFilters($request);

        return Excel::download(new WarehouseFoamExport($filters), 'warehouse-foam.xlsx');
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:in_stock,issued'],
            'foam_code' => ['nullable', 'string', 'max:255'],
            'lot_foaming' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function filteredQuery(array $filters): Builder
    {
        $query = WarehouseFoam::query();

        if (isset($filters['start_date'])) {
            $query->whereDate('received_at', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->whereDate('received_at', '<=', $filters['end_date']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['foam_code'])) {
            $query->where('foam_code', $filters['foam_code']);
        }

        if (isset($filters['lot_foaming'])) {
            $query->where('lot_foaming', $filters['lot_foaming']);
        }

        return $query;
    }

    private function serializeFoam(WarehouseFoam $foam): array
    {
        return [
            'id' => $foam->id,
            'DT_RowId' => "warehouse-foam-row-{$foam->id}",
            'foam_code' => $foam->foam_code,
            'lot_looper' => $foam->lot_looper,
            'type_foam' => $foam->type_foam,
            'qty' => $foam->qty,
            'size_foam' => $foam->size_foam,
            'lot_foaming' => $foam->lot_foaming,
            'location' => $foam->location,
            'status' => $foam->status,
            'received_at' => $foam->received_at->timestamp * 1000,
            'received_at_display' => $foam->received_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
        ];
    }
}
