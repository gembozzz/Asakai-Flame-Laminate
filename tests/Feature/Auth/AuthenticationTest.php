<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->withSession([
            'url.intended' => route('dashboard', absolute: false),
        ])->post('/login', [
            'login' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard.production.realtime', absolute: false));
    }

    public function test_users_can_authenticate_using_their_nip(): void
    {
        $user = User::factory()->create(['nip' => '00123456']);

        $response = $this->post('/login', [
            'login' => $user->nip,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard.production.realtime', absolute: false));
    }

    public function test_admin_is_redirected_to_production_dashboard_after_login(): void
    {
        $user = $this->userWithRole('Admin Flame Laminate');

        $response = $this->post('/login', [
            'login' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard.production.realtime', absolute: false));
    }

    public function test_asakai_is_redirected_to_production_dashboard_after_login(): void
    {
        $user = $this->userWithRole('Asakai Flame Laminate');

        $response = $this->post('/login', [
            'login' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard.production.realtime', absolute: false));
    }

    public function test_authenticated_users_are_redirected_to_production_realtime_from_home_and_ignore_intended_url(): void
    {
        foreach (['Admin Flame Laminate', 'Asakai Flame Laminate'] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->get(route('home'))
                ->assertRedirect(route('dashboard.production.realtime'));
        }

        $user = $this->userWithRole('Operator');
        $this->actingAs($user)
            ->get(route('home'))
            ->assertRedirect(route('dashboard.production.realtime'));

        $this->post('/logout');
        $this->get(route('dashboard'));

        $response = $this->post('/login', [
            'login' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard.production.realtime', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'login' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors([
            'login' => 'NIP/email atau kata sandi salah. Periksa kembali lalu coba lagi.',
        ]);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect(route('login'));
    }

    private function userWithRole(string $roleName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($roleName, 'web'));

        return $user;
    }
}
