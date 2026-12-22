<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_accepts_an_admin_password_with_five_characters(): void
    {
        $this->withAdminEnvironment('12345', function (): void {
            $this->seed(RolePermissionSeeder::class);
            (new AdminUserSeeder())->run();

            $this->assertDatabaseHas('users', ['email' => 'admin@example.com']);
            $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
            $this->assertTrue(Hash::check('12345', $admin->password));
            $this->assertTrue($admin->hasRole('Admin Flame Laminate'));
            $this->assertEqualsCanonicalizing(
                Role::where('guard_name', 'web')->pluck('name')->all(),
                $admin->getRoleNames()->all(),
            );
        });
    }

    public function test_it_rejects_an_admin_password_shorter_than_five_characters(): void
    {
        $this->withAdminEnvironment('1234', function (): void {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('INITIAL_ADMIN_PASSWORD must contain at least 5 characters.');

            (new AdminUserSeeder())->run();
        });
    }

    private function withAdminEnvironment(string $password, callable $callback): void
    {
        $values = [
            'INITIAL_ADMIN_NAME' => 'Admin Flame Laminate',
            'INITIAL_ADMIN_USERNAME' => 'Administrator',
            'INITIAL_ADMIN_EMAIL' => 'admin@example.com',
            'INITIAL_ADMIN_PASSWORD' => $password,
        ];
        $previous = [];

        foreach ($values as $key => $value) {
            $previous[$key] = [
                'process' => getenv($key),
                'env' => $_ENV[$key] ?? null,
                'server' => $_SERVER[$key] ?? null,
                'had_env' => array_key_exists($key, $_ENV),
                'had_server' => array_key_exists($key, $_SERVER),
            ];
            putenv("$key=$value");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        try {
            $callback();
        } finally {
            foreach ($previous as $key => $value) {
                if ($value['process'] === false) {
                    putenv($key);
                } else {
                    putenv("$key={$value['process']}");
                }

                if ($value['had_env']) {
                    $_ENV[$key] = $value['env'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($value['had_server']) {
                    $_SERVER[$key] = $value['server'];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }
}
