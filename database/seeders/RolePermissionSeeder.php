<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'dashboard.view',
            'dashboard.production.view',

            'employee.view',
            'employee.create',
            'employee.edit',
            'employee.delete',

            'attendance.view',
            'attendance.create',
            'attendance.edit',
            'attendance.delete',

            'internal-reject.view',
            'internal-reject.create',
            'internal-reject.edit',
            'internal-reject.delete',

            'calibration-master.view',
            'calibration-master.create',
            'calibration-master.edit',
            'calibration-master.delete',
            'calibration-internal.view',
            'calibration-internal.record',
            'calibration-internal.delete',
            'calibration-internal.setup',
            'calibration-external.view',
            'calibration-external.record',
            'calibration-external.setup',
            'calibration-master-schedule.view',
            'calibration-master-schedule.record',
            'calibration-master-schedule.setup',
            'calibration.export',

            'outflow-defect.view',
            'outflow-defect.create',
            'outflow-defect.edit',
            'outflow-defect.delete',

            'prod-achiev.view',
            'prod-achiev.create',
            'prod-achiev.edit',
            'prod-achiev.delete',

            'downtime.view',
            'downtime.create',
            'downtime.edit',
            'downtime.delete',

            'ppe.view',
            'ppe.create',
            'ppe.edit',
            'ppe.delete',

            'user.view',
            'user.create',
            'user.edit',
            'user.delete',

            'work-accident.view',
            'work-accident.create',
            'work-accident.edit',
            'work-accident.delete',

            'sch-prod.view',
            'sch-prod.create',
            'sch-prod.edit',
            'sch-prod.delete',

            'sch-wip.view',
            'sch-wip.create',
            'sch-wip.edit',
            'sch-wip.delete',
            'sch-wip.export',

            'sch-join-wip.view',
            'sch-join-wip.export',

            'join-wip.entry',
            'join-wip.defect',
            'join-wip.delete',

            'join-foam.view',
            'join-foam.scan',
            'join-foam.scan-delete',
            'join-foam.trial-input',
            'join-foam.track',

            'join-fabric.view',
            'join-fabric.scan',
            'join-fabric.scan-delete',
            'join-fabric.urgent',
            'join-fabric.repair',

            'maketory.view',
            'maketory.scan',

            'foam-receiving.view',
            'foam-receiving.scan',
            'foam-receiving.delete',

            'scrim-receiving.view',
            'scrim-receiving.create',
            'scrim-receiving.edit',
            'scrim-receiving.delete',
            'scrim-receiving.export',

            'fabric-receiving.view',
            'fabric-receiving.create',
            'fabric-receiving.edit',
            'fabric-receiving.delete',
            'fabric-receiving.export',

            'warehouse-fabric.view',
            'warehouse-fabric.update',
            'warehouse-fabric.export',

            'warehouse-fabric-summary.view',
            'warehouse-fabric-summary.export',

            'warehouse-foam.view',
            'warehouse-foam.update',
            'warehouse-foam.issue',
            'warehouse-foam.undo-issue',
            'warehouse-foam.export',

            'warehouse-foam-summary.view',
            'warehouse-foam-summary.export',

            'warehouse-scrim.view',
            'warehouse-scrim.update',
            'warehouse-scrim.export',

            'warehouse-scrim-summary.view',
            'warehouse-scrim-summary.export',

            'warehouse-wip.view',
            'warehouse-wip.update',
            'warehouse-wip.export',

            'warehouse-wip-summary.view',
            'warehouse-wip-summary.export',

            'finish-good.view',
            'finish-good.update-quality',
            'finish-good.ship',
            'finish-good.adjust',
            'finish-good.label',
            'finish-good-summary.view',

            'user.view',
            'user.create',
            'user.edit',
            'user.delete',

            'role.view',
            'role.create',
            'role.edit',
            'role.delete',

            'backup.view',
            'backup.backup',
            'backup.restore',
            'backup.delete',

            'version.view',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $admin = Role::firstOrCreate([
            'name' => 'Admin',
            'guard_name' => 'web',
        ]);

        $supervisor = Role::firstOrCreate([
            'name' => 'Supervisor',
            'guard_name' => 'web',
        ]);

        $operator = Role::firstOrCreate([
            'name' => 'Operator',
            'guard_name' => 'web',
        ]);

        // Admin mendapatkan semua permission
        $admin->givePermissionTo(Permission::all());

        // Supervisor
        $supervisor->givePermissionTo([
            'dashboard.view',
            'dashboard.production.view',

            'employee.view',

            'attendance.view',
            'attendance.create',
            'attendance.edit',

            'internal-reject.view',
            'internal-reject.create',
            'internal-reject.edit',

            'outflow-defect.view',
            'outflow-defect.create',
            'outflow-defect.edit',

            'prod-achiev.view',
            'prod-achiev.create',
            'downtime.view',
            'downtime.create',
            'downtime.edit',
            'downtime.delete',
            'join-foam.view',
            'join-foam.scan',
            'join-foam.scan-delete',
            'join-fabric.view',
            'join-fabric.scan',
            'join-fabric.scan-delete',
            'maketory.view',
            'maketory.scan',
            'foam-receiving.view',
            'foam-receiving.scan',
            'foam-receiving.delete',
        ]);

        // Operator
        $operator->givePermissionTo([
            'dashboard.view',
            'dashboard.production.view',

            'attendance.view',
            'attendance.create',

            'internal-reject.view',
            'internal-reject.create',

            'outflow-defect.view',
            'outflow-defect.create',

            'prod-achiev.view',
            'prod-achiev.create',
            'downtime.view',
            'downtime.create',
            'join-foam.view',
            'join-foam.scan',
            'join-fabric.view',
            'join-fabric.scan',
            'maketory.view',
            'maketory.scan',
            'foam-receiving.view',
            'foam-receiving.scan',
        ]);

        Role::where('guard_name', 'web')->get()->each(
            fn (Role $role) => $role->givePermissionTo('version.view')
        );
    }
}
