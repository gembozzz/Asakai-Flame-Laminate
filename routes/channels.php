<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('dashboard', fn($user) => (bool) $user);
Broadcast::channel('maketory', fn ($user): bool => $user->can('maketory.view'));
Broadcast::channel('production-realtime.{date}', function ($user, string $date): bool {
    if (! $user->can('dashboard.production.view')
        || ! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)) {
        return false;
    }

    [$year, $month, $day] = array_map('intval', explode('-', $date));

    return checkdate($month, $day, $year);
});
