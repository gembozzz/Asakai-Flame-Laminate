<?php

return [
    'demo_enabled' => env('DASHBOARD_DEMO_ENABLED', true),
    'fx' => [
        'confetti' => env('DASHBOARD_FX_CONFETTI', false),
        'skeleton' => env('DASHBOARD_FX_SKELETON', true),
        'sound_default' => env('DASHBOARD_FX_SOUND_DEFAULT', false),
        'sound_volume' => (float) env('DASHBOARD_FX_SOUND_VOLUME', 0.25),
    ],
];
