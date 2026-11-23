<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::query()
            ->where('name', 'dashboard-realtime.view')
            ->where('guard_name', 'web')
            ->first();
        if ($permission) {
            $permission->roles()->detach();
            $permission->delete();
        }
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('dashboard-realtime.view', 'web');
    }
};
