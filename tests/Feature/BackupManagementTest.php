<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BackupManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_backup_delete_permission_can_delete_a_zip_backup(): void
    {
        Storage::fake('local');
        $path = config('backup.backup.name') . '/backup.zip';
        Storage::disk('local')->put($path, 'backup contents');
        $user = $this->userWithPermission('backup.delete');

        $response = $this->actingAs($user)->delete(route('backup.destroy', 'backup.zip'));

        $response->assertRedirect()->assertSessionHas('status', 'File backup berhasil dihapus.');
        Storage::disk('local')->assertMissing($path);
    }

    public function test_delete_rejects_non_zip_files_and_leaves_them_untouched(): void
    {
        Storage::fake('local');
        $path = config('backup.backup.name') . '/important.txt';
        Storage::disk('local')->put($path, 'do not delete');
        $user = $this->userWithPermission('backup.delete');

        $response = $this->actingAs($user)->delete(route('backup.destroy', 'important.txt'));

        $response->assertRedirect()->assertSessionHas('error', 'File backup tidak valid.');
        Storage::disk('local')->assertExists($path);
    }

    public function test_user_without_backup_delete_permission_cannot_delete_a_backup(): void
    {
        Storage::fake('local');
        $path = config('backup.backup.name') . '/backup.zip';
        Storage::disk('local')->put($path, 'backup contents');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete(route('backup.destroy', 'backup.zip'))
            ->assertForbidden();

        Storage::disk('local')->assertExists($path);
    }

    private function userWithPermission(string $permissionName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate($permissionName, 'web');
        $user = User::factory()->create();
        $user->givePermissionTo($permission);

        return $user;
    }
}
