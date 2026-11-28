<?php

namespace App\Http\Controllers;

use App\Exports\FinishGoodShipmentExport;
use App\Exports\WarehouseFinishGoodExport;
use App\Models\FinishGoodMovement;
use App\Models\WarehouseFinishGood;
use App\Services\FinishGoodReportData;
use App\Services\FinishGoodService;
use App\Services\FinishGoodShipmentData;
use App\Support\PdfReport;
use App\Support\ScheduleQrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class WarehouseFinishGoodController extends Controller
{
    public function index(): View
    {
        return view('warehouse-finish-good.index');
    }

    public function data(Request $request, FinishGoodReportData $report): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $items = $report->query($filters)->get()
            ->map(fn (WarehouseFinishGood $finishGood): array => $report->map($finishGood))
            ->values();

        return response()->json(['items' => $items]);
    }

    public function movements(int $id): JsonResponse
    {
        $finishGood = WarehouseFinishGood::query()->findOrFail($id);
        $movements = FinishGoodMovement::query()
            ->where('finish_good_id', $finishGood->getKey())
            ->with([
                'user:id,name',
                'voidedBy:id,name',
                'repairScan.scheduleProduct.header',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (FinishGoodMovement $movement): array => [
                'id' => $movement->getKey(),
                'type' => match ($movement->type) {
                    FinishGoodMovement::TYPE_RECEIPT => 'Penerimaan',
                    FinishGoodMovement::TYPE_SHIPMENT => 'Pengiriman',
                    FinishGoodMovement::TYPE_ADJUSTMENT => 'Penyesuaian',
                    FinishGoodMovement::TYPE_RESTORATION => 'Pemulihan',
                    FinishGoodMovement::TYPE_QUALITY_CHANGE => 'Ubah kualitas',
                    FinishGoodMovement::TYPE_VOID => 'Void',
                    FinishGoodMovement::TYPE_REPAIR => 'REPAIR',
                    default => $movement->type,
                },
                'qty' => (float) $movement->qty,
                'qty_before' => (float) $movement->qty_before,
                'qty_after' => (float) $movement->qty_after,
                'reference_no' => $movement->reference_no,
                'customer' => $movement->customer,
                'user' => $movement->user?->name ?? '-',
                'notes' => $movement->notes,
                'created_at' => $movement->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
                'is_voided' => $movement->voided_at !== null,
                'voided_by' => $movement->voidedBy?->name,
                'join_scan_url' => $movement->type === FinishGoodMovement::TYPE_REPAIR
                    && $movement->repairScan?->scheduleProduct?->header
                    ? route('join-fabric.index', [
                        'schedule_date' => $movement->repairScan->scheduleProduct->header->schedule_date->toDateString(),
                        'shift' => $movement->repairScan->scheduleProduct->header->shift,
                        'scan_id' => $movement->repairScan->getKey(),
                    ])
                    : null,
                'join_scan_id' => $movement->repair_scan_id,
            ]);

        return response()->json([
            'finish_good' => ['fg_code' => $finishGood->fg_code, 'movements' => $movements],
        ]);
    }

    public function updateQuality(Request $request, int $id, FinishGoodService $service): JsonResponse
    {
        $validated = $request->validate([
            'quality_status' => ['required', 'in:ok,hold,repair,ng'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $finishGood = $service->changeQuality(
            WarehouseFinishGood::query()->findOrFail($id),
            $validated['quality_status'],
            $validated['notes'] ?? null,
            (int) $request->user()->getKey(),
        );

        return response()->json(['message' => 'Kualitas Finish Good berhasil diperbarui.', 'quality_status' => $finishGood->quality_status]);
    }

    public function adjust(Request $request, int $id, FinishGoodService $service): JsonResponse
    {
        $validated = $request->validate([
            'qty_counted' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $finishGood = $service->correctQuantity(
            WarehouseFinishGood::query()->findOrFail($id),
            (float) $validated['qty_counted'],
            $validated['reason'],
            (int) $request->user()->getKey(),
        );

        return response()->json([
            'message' => 'Penyesuaian stok berhasil dicatat.',
            'qty_remaining' => (float) $finishGood->qty_remaining,
        ]);
    }

    public function updateLocation(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['present', 'nullable', 'string', 'max:50'],
        ]);
        $finishGood = DB::transaction(function () use ($id, $validated): WarehouseFinishGood {
            $finishGood = WarehouseFinishGood::query()->lockForUpdate()->findOrFail($id);
            $finishGood->location = $validated['location'];
            $finishGood->save();

            return $finishGood;
        });

        return response()->json([
            'message' => 'Lokasi Finish Good berhasil diperbarui.',
            'location' => $finishGood->location,
        ]);
    }

    public function label(int $id): Response
    {
        $finishGood = WarehouseFinishGood::query()->findOrFail($id);

        return Pdf::loadView('pdf.reports.finish-good-label', [
            'finishGood' => $finishGood,
            'qrCode' => ScheduleQrCode::dataUri($finishGood->fg_code),
        ])->setPaper([0, 0, 283.46, 425.2])->stream($finishGood->fg_code.'.pdf');
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new WarehouseFinishGoodExport($this->validatedFilters($request)),
            'warehouse-finish-good.xlsx',
        );
    }

    public function exportPdf(Request $request, FinishGoodReportData $report, PdfReport $pdf): Response
    {
        $filters = $this->validatedFilters($request);
        $records = $report->query($filters);
        $rows = $pdf->mappedRows($records, function (WarehouseFinishGood $finishGood) use ($report): array {
            $mapped = $report->map($finishGood);

            return [
                $mapped['fg_code'], $mapped['production_date'], $mapped['shift'], $mapped['customer'],
                $mapped['fabric'], $mapped['color'], $mapped['ft'], $mapped['size_foam'],
                $mapped['lot_fabric'], $mapped['qty_initial'], $mapped['qty_remaining'],
                $mapped['stock_status'], $mapped['quality_status'], $mapped['location'],
            ];
        });

        return $pdf->stream('pdf.reports.warehouse-finish-good', [
            'filters' => $filters,
            'rows' => $rows,
        ], 'Warehouse Finish Good');
    }

    public function shipping(): View
    {
        return view('warehouse-finish-good.shipping');
    }

    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate(['fg_code' => ['required', 'string', 'max:20']]);
        $finishGood = WarehouseFinishGood::query()->where('fg_code', trim($validated['fg_code']))->first();
        if (! $finishGood) {
            return response()->json(['message' => 'FG Code tidak ditemukan.'], 404);
        }
        if ($finishGood->quality_status !== WarehouseFinishGood::QUALITY_OK) {
            return response()->json(['message' => "{$finishGood->fg_code} tidak dapat dikirim karena kualitasnya ".strtoupper($finishGood->quality_status).'.'], 422);
        }
        if ((float) $finishGood->qty_remaining <= 0) {
            return response()->json(['message' => "{$finishGood->fg_code} tidak memiliki sisa stok."], 422);
        }

        return response()->json([
            'item' => [
                'id' => $finishGood->getKey(),
                'fg_code' => $finishGood->fg_code,
                'fabric' => $finishGood->fabric,
                'color' => $finishGood->color,
                'lot_fabric' => $finishGood->lot_fabric,
                'qty_remaining' => (float) $finishGood->qty_remaining,
            ],
        ]);
    }

    public function ship(Request $request, FinishGoodService $service): JsonResponse
    {
        $validated = $request->validate([
            'customer' => ['required', 'string', 'max:255'],
            'reference_no' => ['required', 'string', 'max:255'],
            'shipment_date' => ['required', 'date_format:Y-m-d'],
            'rolls' => ['required', 'array', 'min:1'],
            'rolls.*.finish_good_id' => ['required', 'integer', 'distinct'],
            'rolls.*.qty' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,9999999999.99'],
        ]);
        $summary = $service->ship(
            $validated['rolls'],
            $validated['reference_no'],
            $validated['customer'],
            $validated['shipment_date'],
            (int) $request->user()->getKey(),
        );

        return response()->json([
            'message' => 'Pengiriman Finish Good berhasil disimpan.',
            ...$summary,
        ]);
    }

    public function shipmentData(Request $request): JsonResponse
    {
        $filters = $this->shipmentFilters($request);
        $items = app(FinishGoodShipmentData::class)->query($filters)
            ->with('finishGood:id,fg_code,fabric,color,lot_fabric')
            ->with('user:id,name')
            ->get()
            ->map(fn (FinishGoodMovement $movement): array => [
                'id' => $movement->getKey(),
                ...app(FinishGoodShipmentData::class)->map($movement),
                'user' => $movement->user?->name ?? '-',
            ]);

        return response()->json(['items' => $items]);
    }

    public function exportShipments(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new FinishGoodShipmentExport($this->shipmentFilters($request)),
            'riwayat-pengiriman-finish-good.xlsx',
        );
    }

    public function exportShipmentsPdf(Request $request, PdfReport $pdf): Response
    {
        $filters = $this->shipmentFilters($request);
        $rows = $pdf->mappedRows(
            app(FinishGoodShipmentData::class)->query($filters)->with('finishGood:id,fg_code,fabric,color,lot_fabric'),
            fn (FinishGoodMovement $movement): array => array_values(app(FinishGoodShipmentData::class)->map($movement)),
        );

        return $pdf->stream('pdf.reports.finish-good-shipments', [
            'filters' => $filters,
            'rows' => $rows,
        ], 'Riwayat Pengiriman Finish Good');
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'customer' => ['nullable', 'string', 'max:255'],
            'fabric' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:255'],
            'quality_status' => ['nullable', 'in:ok,hold,repair,ng'],
            'stock_status' => ['nullable', 'in:tersedia,sebagian,habis'],
            'source_type' => ['nullable', 'in:regular,trial'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function shipmentFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'customer' => ['nullable', 'string', 'max:255'],
            'reference_no' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
