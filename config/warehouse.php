<?php

return [
    'allow_auto_warehouse_on_scan' => env('ALLOW_AUTO_WAREHOUSE_ON_SCAN', true),
    'join_foam_require_receiving' => env('WAREHOUSE_JOIN_FOAM_REQUIRE_RECEIVING', true),
    'join_fabric_require_receiving' => env('WAREHOUSE_JOIN_FABRIC_REQUIRE_RECEIVING', true),
    'join_foam_require_scrim_stock' => env('WAREHOUSE_JOIN_FOAM_REQUIRE_SCRIM_STOCK', false),
    'join_foam_scans_per_wip_roll' => env('WAREHOUSE_JOIN_FOAM_SCANS_PER_WIP_ROLL', 2),
    'join_wip_require_stock' => env('WAREHOUSE_JOIN_WIP_REQUIRE_STOCK', false),
    'lot_production_date_format' => env('WAREHOUSE_LOT_PRODUCTION_DATE_FORMAT', 'dmY'),
    'lot_production_timezone' => 'Asia/Jakarta',
];
