<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'foam-receiving.view',
        'foam-receiving.scan',
        'foam-receiving.delete',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = collect(self::PERMISSIONS)
            ->mapWithKeys(fn (string $name): array => [
                $name => Permission::findOrCreate($name, 'web'),
            ]);

        Role::where('name', 'Admin')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo($permissions->values());

        Role::where('name', 'Supervisor')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo($permissions->values());

        Role::where('name', 'Operator')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo([
                $permissions['foam-receiving.view'],
                $permissions['foam-receiving.scan'],
            ]);
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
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
