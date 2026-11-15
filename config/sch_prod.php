<?php

return [
    'start_time' => '07:30',
    'overtime_end' => '18:00',
    'pauses' => [
        ['start' => '07:00', 'end' => '07:15', 'label' => 'Asakai', 'class' => 'text-warning-600 dark:text-warning-400', 'always' => true],
        ['start' => '07:15', 'end' => '07:30', 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'always' => true],
        ['start' => '10:30', 'end' => '10:40', 'label' => 'Break', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '10:40', 'end' => '10:45', 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
        ['start' => '12:00', 'end' => '13:00', 'friday' => ['end' => '13:30'], 'label' => 'Ishoma', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '13:00', 'end' => '13:20', 'friday' => ['start' => '13:30', 'end' => '13:45'], 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
        ['start' => '16:00', 'end' => '16:10', 'label' => 'Break', 'class' => 'text-warning-600 dark:text-warning-400'],
        ['start' => '16:10', 'end' => '16:25', 'label' => 'JSU', 'class' => 'text-brand-600 dark:text-brand-400', 'show_with_previous' => true],
    ],
];
