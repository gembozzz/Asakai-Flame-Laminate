<?php

namespace App\Support;

final class JoinFabricUrgentEvent
{
    public const CREATED = 'created';

    public const POSITION_CHANGED = 'position_changed';

    public const ROLLS_ADDED = 'rolls_added';

    public const CANCELED = 'canceled';

    private function __construct() {}
}
