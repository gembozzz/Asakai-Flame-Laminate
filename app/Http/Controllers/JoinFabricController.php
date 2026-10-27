<?php

namespace App\Http\Controllers;

use App\Http\Requests\JoinFabricScanRequest;
use App\Http\Requests\JoinFabricScheduleScanRequest;
use App\Models\JoinFabricScan;
use App\Services\JoinFabricScanService;
use App\Services\JoinFabricScheduleResolver;
use App\Services\JoinFabricSlotBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JoinFabricController extends Controller
{
    public function __construct(
        private readonly JoinFabricScheduleResolver $scheduleResolver,
        private readonly JoinFabricSlotBuilder $slotBuilder,
        private readonly JoinFabricScanService $scanService,
    ) {}

    public function index(): View
    {
        return view('production.join-fabric');
    }

    public function resolve(JoinFabricScheduleScanRequest $request): JsonResponse
    {
        $header = $this->scheduleResolver->resolve($request->validated('schedule_code'));
        $viewModel = $this->slotBuilder->build($header);

        return response()->json([
            'message' => 'Schedule Produksi berhasil ditemukan.',
            'schedule' => [
                'prod_id' => $header->prod_id,
                'schedule_date' => $header->schedule_date->format('Y-m-d'),
                'shift' => $header->shift,
                'revisi' => $header->revisi,
            ],
            'items' => $viewModel['items'],
            'summary' => $viewModel['summary'],
        ]);
    }

    public function scan(JoinFabricScanRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $header = $this->scheduleResolver->resolve($validated['schedule_code']);
        $result = $this->scanService->scan(
            $header,
            $validated['barcode'],
            (int) $request->user()->getKey(),
        );

        return response()->json($result);
    }

    public function destroy(Request $request, JoinFabricScan $scan): JsonResponse
    {
        return response()->json(
            $this->scanService->cancel($scan, (int) $request->user()->getKey()),
        );
    }
}
