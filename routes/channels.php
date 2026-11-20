<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('dashboard', fn($user) => (bool) $user);
Broadcast::channel('maketory', fn ($user): bool => $user->can('maketory.view'));
