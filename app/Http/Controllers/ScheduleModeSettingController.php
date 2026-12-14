<?php

namespace App\Http\Controllers;

use App\Services\ScheduleModeSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleModeSettingController extends Controller
{
    public function show(ScheduleModeSettingService $settings): JsonResponse
    {
        return response()->json(['mode' => $settings->getMode()]);
    }

    public function update(
        Request $request,
        ScheduleModeSettingService $settings,
    ): JsonResponse {
        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:one-shift,two-shift'],
        ]);
        $settings->setMode($validated['mode']);

        return response()->json(['mode' => $validated['mode']]);
    }
}
