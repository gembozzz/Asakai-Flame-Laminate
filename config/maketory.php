<?php

return [
    'timezone' => env('MAKETORY_TIMEZONE', 'Asia/Jakarta'),
    'production_day_cutoff' => env('MAKETORY_PRODUCTION_DAY_CUTOFF', '00:00:00'),
    'shifts' => [
        'shift-1' => [
            'label' => 'Shift 1',
            'start' => '07:00',
            'end' => '15:00',
        ],
        'shift-2' => [
            'label' => 'Shift 2',
            'start' => '15:00',
            'end' => '23:00',
        ],
        'shift-3' => [
            'label' => 'Shift 3',
            'start' => '23:00',
            'end' => '07:00',
        ],
    ],
];
