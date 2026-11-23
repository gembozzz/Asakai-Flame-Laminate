<?php

namespace App\Http\Controllers;

use App\Services\DashboardRealtimeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardRealtimeController extends Controller
{
    public function __construct(private readonly DashboardRealtimeService $service) {}

    public function production(): View
    {
        return view('dashboard.production-realtime', [
            'interval' => (int) config('dashboard_realtime.slide_interval_ms', 20000),
            'pollInterval' => (int) config('dashboard_realtime.poll_interval_ms', 15000),
            'runtimeConfig' => [
                'interval' => (int) config('dashboard_realtime.slide_interval_ms', 20000),
                'pollInterval' => (int) config('dashboard_realtime.poll_interval_ms', 15000),
                'downtimeUrl' => route('dashboard.production.realtime.downtime', [], false),
                'demoEnabled' => (bool) config('dashboard.demo_enabled', true),
                'fx' => config('dashboard.fx', []),
            ],
        ]);
    }

    public function productionData(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json($this->service->production(
            $validated['date'] ?? null,
        ));
    }
}
