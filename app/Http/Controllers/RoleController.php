<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Daftar role dan permission.
     */
    public function index()
    {
        $roles = Role::with('permissions')
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get();

        $permissionGroups = $this->permissionGroups();

        $permissions = Permission::where('guard_name', 'web')
            ->orderBy('name')
            ->get();

        return view('role.role', compact(
            'roles',
            'permissions',
            'permissionGroups'
        ));
    }

    /**
     * Simpan role baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                'unique:roles,name',
            ],

            'permissions' => [
                'nullable',
                'array',
            ],

            'permissions.*' => [
                'exists:permissions,name',
            ],
        ]);

        $role = Role::create([
            'name' => $validated['name'],
            'guard_name' => 'web',
        ]);

        $role->syncPermissions(array_unique([
            ...($validated['permissions'] ?? []),
            'version.view',
        ]));

        return redirect()
            ->route('role.index')
            ->with('success', 'Role berhasil dibuat.');
    }

    /**
     * Update role dan permission.
     */
    public function update(Request $request, Role $role)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                'unique:roles,name,'.$role->id,
            ],

            'permissions' => [
                'nullable',
                'array',
            ],

            'permissions.*' => [
                'exists:permissions,name',
            ],
        ]);

        $role->update([
            'name' => $validated['name'],
        ]);

        $role->syncPermissions(array_unique([
            ...($validated['permissions'] ?? []),
            'version.view',
        ]));

        return redirect()
            ->route('role.index')
            ->with('success', 'Role berhasil diperbarui.');
    }

    /**
     * Hapus role.
     */
    public function destroy(Role $role)
    {
        // Jangan izinkan menghapus Admin.
        if (strtolower($role->name) === 'admin') {
            return redirect()
                ->route('role')
                ->with('error', 'Role Admin tidak dapat dihapus.');
        }

        $role->delete();

        return redirect()
            ->route('role.index')
            ->with('success', 'Role berhasil dihapus.');
    }

    /**
     * Group permission berdasarkan modul.
     */
    private function permissionGroups(): array
    {
        return [
            'Dashboard' => [
                'dashboard.view',
                'dashboard.production.view',
            ],

            'User' => [
                'user.view',
                'user.create',
                'user.edit',
                'user.delete',
            ],

            'Role & Permission' => [
                'role.view',
                'role.create',
                'role.edit',
                'role.delete',
            ],

            'Karyawan' => [
                'employee.view',
                'employee.create',
                'employee.edit',
                'employee.delete',
            ],

            'Item Master' => [
                'item-master.view',
                'item-master.create',
                'item-master.edit',
                'item-master.delete',
            ],

            'Attendance' => [
                'attendance.view',
                'attendance.create',
                'attendance.edit',
                'attendance.delete',
            ],

            'Internal Reject' => [
                'internal-reject.view',
                'internal-reject.create',
                'internal-reject.edit',
                'internal-reject.delete',
            ],

            'Master Alat' => [
                'calibration-master.view',
                'calibration-master.create',
                'calibration-master.edit',
                'calibration-master.delete',
            ],

            'Kalibrasi Internal' => [
                'calibration-internal.view',
                'calibration-internal.record',
                'calibration-internal.delete',
                'calibration-internal.setup',
            ],

            'Kalibrasi External' => [
                'calibration-external.view',
                'calibration-external.record',
                'calibration-external.setup',
            ],

            'Schedule Master Alat' => [
                'calibration-master-schedule.view',
                'calibration-master-schedule.record',
                'calibration-master-schedule.setup',
            ],

            'Ekspor Kalibrasi' => [
                'calibration.export',
            ],

            'Outflow Defect' => [
                'outflow-defect.view',
                'outflow-defect.create',
                'outflow-defect.edit',
                'outflow-defect.delete',
            ],

            'Production Achievement' => [
                'prod-achiev.view',
                'prod-achiev.create',
                'prod-achiev.edit',
                'prod-achiev.delete',
            ],

            'Kecelakaan Kerja' => [
                'work-accident.view',
                'work-accident.create',
                'work-accident.edit',
                'work-accident.delete',
            ],

            'APD' => [
                'ppe.view',
                'ppe.create',
                'ppe.edit',
                'ppe.delete',
            ],

            'Backup' => [
                'backup.view',
                'backup.backup',
                'backup.restore',
                'backup.delete',
            ],

            'Version' => [
                'version.view',
            ],

            'Jadwal Produksi' => [
                'sch-prod.view',
                'sch-prod.create',
                'sch-prod.edit',
                'sch-prod.delete',
            ],

            'Jadwal WIP' => [
                'sch-wip.view',
                'sch-wip.create',
                'sch-wip.edit',
                'sch-wip.delete',
                'sch-wip.export',
            ],

            'Jadwal Join WIP' => [
                'sch-join-wip.view',
                'sch-join-wip.export',
            ],

            'Join Foam' => [
                'join-foam.view',
                'join-foam.scan',
                'join-foam.scan-delete',
                'join-foam.trial-input',
                'join-foam.track',
            ],

            'Join WIP' => [
                'join-wip.view',
                'join-wip.entry',
                'join-wip.defect',
                'join-wip.delete',
            ],

            'Join Fabric' => [
                'join-fabric.view',
                'join-fabric.scan',
                'join-fabric.scan-delete',
                'join-fabric.delete',
                'join-fabric.urgent',
                'join-fabric.repair',
            ],

            'Maketory' => [
                'maketory.view',
                'maketory.scan',
            ],

            'Foam Receiving' => [
                'foam-receiving.view',
                'foam-receiving.scan',
                'foam-receiving.delete',
            ],
            'Scrim Receiving' => [
                'scrim-receiving.view',
                'scrim-receiving.create',
                'scrim-receiving.edit',
                'scrim-receiving.delete',
                'scrim-receiving.export',
            ],
            'Fabric Receiving' => [
                'fabric-receiving.view',
                'fabric-receiving.create',
                'fabric-receiving.edit',
                'fabric-receiving.delete',
                'fabric-receiving.export',
            ],
            'Downtime' => [
                'downtime.view',
                'downtime.create',
                'downtime.edit',
                'downtime.delete',
            ],
            'Warehouse Foam' => [
                'warehouse-foam.view',
                'warehouse-foam.update',
                'warehouse-foam.issue',
                'warehouse-foam.undo-issue',
                'warehouse-foam.export',
            ],

            'Warehouse Foam Summary' => [
                'warehouse-foam-summary.view',
                'warehouse-foam-summary.export',
            ],
            'Warehouse Scrim' => [
                'warehouse-scrim.view',
                'warehouse-scrim.update',
                'warehouse-scrim.export',
            ],
            'Warehouse Fabric' => [
                'warehouse-fabric.view',
                'warehouse-fabric.update',
                'warehouse-fabric.export',
            ],
            'Warehouse Finish Good' => [
                'finish-good.view',
                'finish-good.update-quality',
                'finish-good.ship',
                'finish-good.adjust',
                'finish-good.label',
            ],
            'Warehouse Fabric Summary' => [
                'warehouse-fabric-summary.view',
                'warehouse-fabric-summary.export',
            ],
            'Warehouse Scrim Summary' => [
                'warehouse-scrim-summary.view',
                'warehouse-scrim-summary.export',
            ],
            'Warehouse WIP' => [
                'warehouse-wip.view',
                'warehouse-wip.update',
                'warehouse-wip.export',
            ],
            'Warehouse WIP Summary' => [
                'warehouse-wip-summary.view',
                'warehouse-wip-summary.export',
            ],
            'Warehouse Finish Good Summary' => [
                'finish-good-summary.view',
            ],
        ];
    }
}
