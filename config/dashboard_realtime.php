<?php

return [
    'slide_interval_ms' => (int) env('DASHBOARD_REALTIME_SLIDE_INTERVAL_MS', 20000),
    'poll_interval_ms' => (int) env('DASHBOARD_REALTIME_POLL_INTERVAL_MS', 15000),
    'cache_seconds' => (int) env('DASHBOARD_REALTIME_CACHE_SECONDS', 3),
];
