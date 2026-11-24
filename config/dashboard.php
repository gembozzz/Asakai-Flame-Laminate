<?php

return [
    'demo_enabled' => env('DASHBOARD_DEMO_ENABLED', true),
    'next_item_tolerance_min' => (int) env('DASHBOARD_NEXT_ITEM_TOLERANCE_MIN', 15),
    'stale_scan_minutes' => (int) env('DASHBOARD_STALE_SCAN_MINUTES', 30),
    'allocation_mode' => env('DASHBOARD_ALLOCATION_MODE', 'nearest_time'),
    'fx' => [
        'confetti' => env('DASHBOARD_FX_CONFETTI', false),
        'skeleton' => env('DASHBOARD_FX_SKELETON', true),
        'sound_default' => env('DASHBOARD_FX_SOUND_DEFAULT', false),
        'sound_volume' => (float) env('DASHBOARD_FX_SOUND_VOLUME', 0.25),
    ],
];
