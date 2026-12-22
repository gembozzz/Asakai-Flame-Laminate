<?php

$shiftMode = 'one-shift';

$shift1 = [
    'start_time' => '07:30',
    'regular_end' => '16:00',
    'overtime_end' => '20:00',
    'pauses' => [
        ['start' => '07:00', 'end' => '07:15', 'label' => 'Asakai', 'class' => 'text-warning-600 dark:text-warning-400', 'always' => true],
        ['start' => '07:15', 'end' => '07:30', 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'always' => true],
        ['start' => '10:30', 'end' => '10:40', 'label' => 'Break', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '10:40', 'end' => '10:45', 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
        ['start' => '12:00', 'end' => '13:00', 'friday' => ['end' => '13:30'], 'label' => 'Ishoma', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '13:00', 'end' => '13:20', 'friday' => ['start' => '13:30', 'end' => '13:45'], 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
        ['start' => '16:00', 'end' => '16:10', 'label' => 'Break', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '16:10', 'end' => '16:25', 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
        ['start' => '18:00', 'end' => '19:00', 'label' => 'Ishoma', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '19:00', 'end' => '19:20', 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
    ],
];

$oneShift = [
    ...$shift1,
    'overtime_start' => '16:00',
    'overtime_end' => '24:00',
];

$shift2 = [
    'start_time' => '20:00',
    'regular_end' => '05:00',
    'regular_end_day_offset' => 1,
    'overtime_start' => '19:00',
    'overtime_end' => '07:00',
    'overtime_end_day_offset' => 1,
    'pauses' => [
        ['start' => '20:00', 'end' => '20:15', 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'always' => true],
        ['start' => '22:00', 'end' => '22:10', 'label' => 'Break', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '22:10', 'end' => '22:30', 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
        ['start' => '00:00', 'start_day_offset' => 1, 'end' => '01:00', 'end_day_offset' => 1, 'label' => 'Ishoma', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '01:00', 'start_day_offset' => 1, 'end' => '01:20', 'end_day_offset' => 1, 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
        ['start' => '03:00', 'start_day_offset' => 1, 'end' => '03:10', 'end_day_offset' => 1, 'label' => 'Break', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '03:10', 'start_day_offset' => 1, 'end' => '03:30', 'end_day_offset' => 1, 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
    ],
];

return [
    'mode' => $shiftMode,
    ...$shift1,
    'modes' => [
        'one-shift' => $oneShift,
        'two-shift' => null,
    ],
    'shifts' => [
        'Shift 1' => $shift1,
        'Shift 2' => $shift2,
    ],
];
