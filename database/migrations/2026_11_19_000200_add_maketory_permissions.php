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

        $view = Permission::findOrCreate('maketory.view', 'web');
        $scan = Permission::findOrCreate('maketory.scan', 'web');

        foreach (['Admin', 'Supervisor'] as $roleName) {
            Role::query()
                ->where('name', $roleName)
                ->where('guard_name', 'web')
                ->first()
                ?->givePermissionTo([$view, $scan]);
        }

        Role::query()
            ->where('name', 'Operator')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo([$view, $scan]);
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['maketory.view', 'maketory.scan'] as $name) {
            $permission = Permission::query()
                ->where('name', $name)
                ->where('guard_name', 'web')
                ->first();

            if ($permission) {
                $permission->roles()->detach();
                $permission->delete();
            }
        }
    }
};
