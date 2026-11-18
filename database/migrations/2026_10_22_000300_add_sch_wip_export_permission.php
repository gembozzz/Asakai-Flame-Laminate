<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();
            $permission = DB::table('permissions')
                ->where('name', 'sch-wip.export')
                ->where('guard_name', 'web')
                ->first();

            $permissionId = $permission?->id ?? DB::table('permissions')->insertGetId([
                'name' => 'sch-wip.export',
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $viewPermissionId = DB::table('permissions')
                ->where('name', 'sch-wip.view')
                ->where('guard_name', 'web')
                ->value('id');

            if ($viewPermissionId === null) {
                return;
            }

            $roleIds = DB::table('role_has_permissions')
                ->where('permission_id', $viewPermissionId)
                ->pluck('role_id');

            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        });
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')
            ->where('name', 'sch-wip.export')
            ->where('guard_name', 'web')
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::table('role_has_permissions')
            ->where('permission_id', $permissionId)
            ->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();
    }
};
