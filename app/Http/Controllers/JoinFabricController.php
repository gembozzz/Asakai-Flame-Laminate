<?php

namespace App\Http\Controllers;

use App\Http\Requests\JoinFabricScanRequest;
use App\Http\Requests\JoinFabricRepairScanRequest;
use App\Http\Requests\JoinFabricManualUsageRequest;
use App\Http\Requests\JoinFabricScheduleScanRequest;
use App\Models\JoinFabricScan;
use App\Services\JoinFabricScanService;
use App\Services\JoinFabricManualUsageService;
use App\Services\JoinFabricRepairScanService;
use App\Services\JoinFabricScheduleResolver;
use App\Services\JoinFabricSlotBuilder;
use App\Services\JoinFabricTrialQrService;
use App\Services\JoinFabricUrgentScheduleService;
use App\Services\SchProdRevisionHistoryService;
use App\ValueObjects\JoinFabricCommonBarcode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class JoinFabricController extends Controller
{
    public function __construct(
        private readonly JoinFabricScheduleResolver $scheduleResolver,
        private readonly JoinFabricSlotBuilder $slotBuilder,
        private readonly JoinFabricScanService $scanService,
        private readonly JoinFabricManualUsageService $manualUsageService,
        private readonly JoinFabricTrialQrService $trialQrService,
    ) {}

    public function index(): View
    {
        return view('production.join-fabric');
    }

    public function resolve(JoinFabricScheduleScanRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $header = isset($validated['schedule_date'], $validated['shift'])
            ? $this->scheduleResolver->resolveByIdentity($validated['schedule_date'], $validated['shift'])
            : (($validated['exact_revision'] ?? false)
                ? $this->scheduleResolver->resolveExact($validated['schedule_code'])
                : $this->scheduleResolver->resolve($validated['schedule_code']));
        $viewModel = $this->slotBuilder->build($header);
        $requestedCode = trim((string) ($validated['schedule_code'] ?? ''));
        $openedOlderRevision = $requestedCode !== ''
            && mb_strtolower($requestedCode) !== mb_strtolower($header->prod_id);

        return response()->json([
            'message' => $openedOlderRevision
                ? 'QR jadwal lama dibuka ke revisi terbaru.'
                : 'Schedule Produksi berhasil ditemukan.',
            'opened_latest_revision' => $openedOlderRevision,
            'schedule' => [
                'prod_id' => $header->prod_id,
                'schedule_date' => $header->schedule_date->format('Y-m-d'),
                'shift' => $header->shift,
                'revisi' => $header->revisi,
                'schedule_version' => $header->schedule_version,
                ...$this->scheduleHistory($header),
            ],
            'items' => $viewModel['items'],
            'summary' => $viewModel['summary'],
            'manual_history' => $viewModel['manual_history'],
        ]);
    }

    public function revision(JoinFabricScheduleScanRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $header = isset($validated['schedule_date'], $validated['shift'])
            ? $this->scheduleResolver->resolveByIdentity($validated['schedule_date'], $validated['shift'])
            : $this->scheduleResolver->resolve($validated['schedule_code']);

        return response()->json([
            'schedule' => [
                'prod_id' => $header->prod_id,
                'schedule_date' => $header->schedule_date->format('Y-m-d'),
                'shift' => $header->shift,
                'revisi' => (int) $header->revisi,
                'schedule_version' => (int) $header->schedule_version,
            ],
        ]);
    }

    public function storeTrialQr(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
            'qr' => ['required', 'string', 'max:2048'],
        ]);
        $header = $this->scheduleResolver->resolve($validated['schedule_code']);
        $result = $this->trialQrService->add(
            $header,
            $validated['qr'],
            (int) $request->user()->getKey(),
        );
        $header = $result['header'];
        unset($result['header'], $result['product']);

        return response()->json([
            ...$result,
            'schedule' => [
                'prod_id' => $header->prod_id,
                'schedule_date' => $header->schedule_date->format('Y-m-d'),
                'shift' => $header->shift,
                'revisi' => $header->revisi,
                'schedule_version' => $header->schedule_version,
                ...$this->scheduleHistory($header),
            ],
        ]);
    }

    public function scan(JoinFabricScanRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $header = $this->scheduleResolver->resolve($validated['schedule_code']);
        if (JoinFabricCommonBarcode::matches($validated['barcode'])) {
            return response()->json(
                $this->scanService->commonItemOptions($header, $validated['barcode']),
            );
        }

        $result = $this->scanService->scan(
            $header,
            $validated['barcode'],
            (int) $request->user()->getKey(),
            $validated['confirmation_type'] ?? null,
            $request->user()->can('join-fabric.urgent'),
            $validated['urgent'] ?? null,
            $validated['confirmation_revision'] ?? null,
            $validated['confirmation_schedule_version'] ?? null,
            (bool) ($validated['auto_stock_confirmed'] ?? false),
        );
        return response()->json($result);
    }

    public function previewCommonScan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
            'barcode' => ['required', 'string', 'max:255'],
            'item_id' => ['required', 'string', 'max:50'],
        ]);
        $header = $this->scheduleResolver->resolve($validated['schedule_code']);

        return response()->json($this->scanService->previewCommonBarcode(
            $header,
            $validated['barcode'],
            $validated['item_id'],
        ));
    }

    public function checkDuplicate(
        Request $request,
        JoinFabricRepairScanService $repairScanService,
    ): JsonResponse {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
            'barcode' => ['required', 'string', 'max:255'],
        ]);
        $header = $this->scheduleResolver->resolve($validated['schedule_code']);

        return response()->json($repairScanService->check($header, $validated['barcode']));
    }

    public function storeRepairScan(
        JoinFabricRepairScanRequest $request,
        JoinFabricRepairScanService $repairScanService,
    ): JsonResponse {
        $validated = $request->validated();
        $header = $this->scheduleResolver->resolve($validated['schedule_code']);
        $result = $repairScanService->record(
            $header,
            $validated['barcode'],
            (float) $validated['repair_qty'],
            $validated['repair_note'],
            (int) $request->user()->getKey(),
        );
        return response()->json($result);
    }

    public function destroy(Request $request, JoinFabricScan $scan): JsonResponse
    {
        $result = $this->scanService->cancel($scan, (int) $request->user()->getKey());
        return response()->json($result);
    }

    public function storeManual(JoinFabricManualUsageRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $header = $this->scheduleResolver->resolve($validated['schedule_code']);

        $result = $this->manualUsageService->create(
            $header,
            $validated['product_uid'],
            $validated['lot_fabric'],
            (float) $validated['qty_fabric'],
            $validated['notes'] ?? null,
            (int) $request->user()->getKey(),
        );
        return response()->json($result);
    }

    public function updateManual(JoinFabricManualUsageRequest $request, JoinFabricScan $scan): JsonResponse
    {
        $validated = $request->validated();
        $header = $this->scheduleResolver->resolve($validated['schedule_code']);

        $result = $this->manualUsageService->update(
            $header,
            $scan,
            $validated['product_uid'],
            $validated['lot_fabric'],
            (float) $validated['qty_fabric'],
            $validated['notes'] ?? null,
            (int) $request->user()->getKey(),
        );
        return response()->json($result);
    }

    public function destroyManual(Request $request, JoinFabricScan $scan): JsonResponse
    {
        $result = $this->manualUsageService->cancel($scan, (int) $request->user()->getKey());
        return response()->json($result);
    }

    public function moveUrgentPosition(
        Request $request,
        string $productUid,
        JoinFabricUrgentScheduleService $urgentScheduleService,
    ): JsonResponse {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
            'position' => [
                'required',
                'string',
                'max:32',
                'regex:/\A(0|[1-9][0-9]*)[a-z]{1,8}\z/i',
            ],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'expected_schedule_version' => ['required', 'integer', 'min:0'],
        ]);
        $header = $this->scheduleResolver->resolve($validated['schedule_code']);
        if (mb_strtolower(trim($validated['schedule_code'])) !== mb_strtolower(trim($header->prod_id))) {
            throw ValidationException::withMessages([
                'schedule_code' => 'Jadwal sudah berubah. Muat ulang untuk melihat perubahan.',
            ]);
        }
        $header = $urgentScheduleService->movePosition(
            $header,
            $productUid,
            $validated['position'],
            (int) $request->user()->getKey(),
            (int) $validated['expected_revision'],
            (int) $validated['expected_schedule_version'],
        );
        $viewModel = $this->slotBuilder->build($header);

        return response()->json([
            'message' => 'Posisi produk urgent berhasil diubah dan jadwal telah direvisi.',
            'schedule' => [
                'prod_id' => $header->prod_id,
                'schedule_date' => $header->schedule_date->format('Y-m-d'),
                'shift' => $header->shift,
                'revisi' => $header->revisi,
                'schedule_version' => $header->schedule_version,
                ...$this->scheduleHistory($header),
            ],
            'updated_items' => array_values(array_filter(
                $viewModel['items'],
                fn (array $item): bool => (bool) ($item['is_urgent'] ?? false),
            )),
            'ordered_row_keys' => array_column($viewModel['items'], 'row_key'),
            'summary' => $viewModel['summary'],
        ]);
    }


    private function scheduleHistory(\App\Models\SchProdHeader $header): array
    {
        return [
            'created_by' => $header->creator?->name,
            'created_at' => $header->created_at?->format('d/m/Y H:i'),
            'revision_reason' => $header->revision_reason,
            'revision_history' => app(SchProdRevisionHistoryService::class)->forHeader($header),
        ];
    }

}
