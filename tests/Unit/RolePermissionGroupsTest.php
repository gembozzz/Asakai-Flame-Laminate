<?php

namespace Tests\Unit;

use App\Http\Controllers\RoleController;
use ReflectionMethod;
use Tests\TestCase;

class RolePermissionGroupsTest extends TestCase
{
    public function test_dashboard_permissions_include_production_realtime(): void
    {
        $permissionGroups = (new ReflectionMethod(RoleController::class, 'permissionGroups'))
            ->invoke(new RoleController);

        $this->assertSame([
            'dashboard.view',
            'dashboard.production.view',
        ], $permissionGroups['Dashboard']);
    }

    public function test_schedule_permissions_are_grouped_by_schedule_type(): void
    {
        $permissionGroups = (new ReflectionMethod(RoleController::class, 'permissionGroups'))
            ->invoke(new RoleController);

        $this->assertSame([
            'sch-prod.view',
            'sch-prod.create',
            'sch-prod.edit',
            'sch-prod.delete',
        ], $permissionGroups['Jadwal Produksi']);
        $this->assertSame([
            'sch-wip.view',
            'sch-wip.create',
            'sch-wip.edit',
            'sch-wip.delete',
            'sch-wip.export',
        ], $permissionGroups['Jadwal WIP']);
        $this->assertSame([
            'sch-join-wip.view',
            'sch-join-wip.export',
        ], $permissionGroups['Jadwal Join WIP']);
    }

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
