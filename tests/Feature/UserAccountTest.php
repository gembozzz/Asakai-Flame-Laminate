<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_be_created_with_nip_and_without_email(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('user.create', 'web'));
        $role = Role::create(['name' => 'Operator', 'guard_name' => 'web']);

        $response = $this->actingAs($manager)->post(route('user.store'), [
            'name' => 'Operator Baru',
            'username' => 'operator-baru',
            'nip' => '00123456',
            'email' => '',
            'password' => 'abcde',
            'password_confirmation' => 'abcde',
            'role' => $role->name,
        ]);

        $response->assertRedirect(route('user'));
        $this->assertDatabaseHas('users', [
            'username' => 'operator-baru',
            'nip' => '00123456',
            'email' => null,
        ]);
        $createdUser = User::query()->where('nip', '00123456')->firstOrFail();
        $this->assertTrue($createdUser->hasRole($role));
        $this->assertTrue(Hash::check('abcde', $createdUser->password));
    }

    public function test_user_update_accepts_empty_email_and_syncs_selected_role(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('user.edit', 'web'));
        $oldRole = Role::create(['name' => 'Old Role', 'guard_name' => 'web']);
        $newRole = Role::create(['name' => 'New Role', 'guard_name' => 'web']);
        $account = User::factory()->create();
        $account->assignRole($oldRole);

        $response = $this->actingAs($manager)->put(route('user.update', $account), [
            'name' => $account->name,
            'username' => $account->username,
            'nip' => $account->nip,
            'email' => '',
            'role' => $newRole->name,
            'password' => 'abcde',
            'password_confirmation' => 'abcde',
        ]);

        $response->assertRedirect(route('user'));
        $this->assertDatabaseHas('users', [
            'id' => $account->id,
            'email' => null,
        ]);
        $this->assertTrue($account->fresh()->hasRole($newRole));
        $this->assertFalse($account->fresh()->hasRole($oldRole));
        $this->assertTrue(Hash::check('abcde', $account->fresh()->password));
    }

    public function test_create_and_update_reject_passwords_shorter_than_five_characters(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(
            Permission::findOrCreate('user.create', 'web'),
            Permission::findOrCreate('user.edit', 'web'),
        );
        $role = Role::create(['name' => 'Password Test Role', 'guard_name' => 'web']);
        $user = User::factory()->create();

        $this->actingAs($manager)->post(route('user.store'), [
            'name' => 'Short Password',
            'username' => 'short-password',
            'nip' => '00111222',
            'email' => '',
            'password' => 'abcd',
            'password_confirmation' => 'abcd',
            'role' => $role->name,
        ])->assertSessionHasErrors('password');

        $this->put(route('user.update', $user), [
            'name' => $user->name,
            'username' => $user->username,
            'nip' => $user->nip,
            'email' => $user->email,
            'password' => 'abcd',
            'password_confirmation' => 'abcd',
            'role' => $role->name,
        ])->assertSessionHasErrors('password');
    }

    public function test_edit_user_role_select_is_bound_to_the_loaded_role(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(
            Permission::findOrCreate('user.view', 'web'),
            Permission::findOrCreate('user.edit', 'web'),
        );
        $role = Role::create(['name' => 'Operator Role', 'guard_name' => 'web']);
        $account = User::factory()->create();
        $account->assignRole($role);

        $response = $this->actingAs($manager)->get(route('user'));

        $response->assertOk()
            ->assertSee('x-model="form.role"', false)
            ->assertSee('Operator Role');
    }

    public function test_user_create_and_edit_modals_scroll_inside_the_panel(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(
            Permission::findOrCreate('user.view', 'web'),
            Permission::findOrCreate('user.create', 'web'),
            Permission::findOrCreate('user.edit', 'web'),
        );

        $this->actingAs($manager)
            ->get(route('user'))
            ->assertOk()
            ->assertSee('max-h-[calc(100dvh-2rem)] w-full flex-col overflow-hidden', false)
            ->assertSee('min-h-0 flex-1 overflow-y-auto p-5 sm:p-6', false);
    }

    public function test_profile_can_be_updated_without_an_email_address(): void
    {
        $user = User::factory()->create(['email' => null]);

        $response = $this->actingAs($user)->put('/profile', [
            'name' => $user->name,
            'username' => $user->username,
            'email' => '',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => null,
        ]);
    }
}
