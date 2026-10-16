<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $view = Permission::findOrCreate('join-foam.view', 'web');
        $scan = Permission::findOrCreate('join-foam.scan', 'web');
        $delete = Permission::findOrCreate('join-foam.scan-delete', 'web');

        Role::where('name', 'Admin')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo([$view, $scan, $delete]);

        Role::where('name', 'Supervisor')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo([$view, $scan, $delete]);

        Role::where('name', 'Operator')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo([$view, $scan]);
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['join-foam.view', 'join-foam.scan', 'join-foam.scan-delete'] as $name) {
            $permission = Permission::where('name', $name)
                ->where('guard_name', 'web')
                ->first();

            if ($permission) {
                $permission->roles()->detach();
                $permission->delete();
            }
        }
    }
};
