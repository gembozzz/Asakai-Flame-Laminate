<?php

namespace Tests\Unit;

use App\Http\Controllers\RoleController;
use ReflectionMethod;
use Tests\TestCase;

class RolePermissionGroupsTest extends TestCase
{
    public function test_finish_good_permissions_match_the_registered_permission_names(): void
    {
        $permissionGroups = (new ReflectionMethod(RoleController::class, 'permissionGroups'))
            ->invoke(new RoleController);

        $this->assertSame([
            'finish-good.view',
            'finish-good.update-quality',
            'finish-good.ship',
            'finish-good.adjust',
            'finish-good.label',
        ], $permissionGroups['Warehouse Finish Good']);
        $this->assertSame([
            'finish-good-summary.view',
        ], $permissionGroups['Warehouse Finish Good Summary']);
        $this->assertSame([
            'maketory.view',
            'maketory.scan',
        ], $permissionGroups['Maketory']);
    }
}
