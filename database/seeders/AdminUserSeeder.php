<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $name = trim((string) env('INITIAL_ADMIN_NAME'));
        $username = trim((string) env('INITIAL_ADMIN_USERNAME'));
        $email = trim((string) env('INITIAL_ADMIN_EMAIL'));
        $password = (string) env('INITIAL_ADMIN_PASSWORD');

        if ($name === '' || $username === '' || $email === '' || $password === '') {
            throw new RuntimeException(
                'Set INITIAL_ADMIN_NAME, INITIAL_ADMIN_USERNAME, INITIAL_ADMIN_EMAIL, '
                .'and INITIAL_ADMIN_PASSWORD in .env before seeding.',
            );
        }

        if (mb_strlen($password) < 5) {
            throw new RuntimeException('INITIAL_ADMIN_PASSWORD must contain at least 5 characters.');
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'username' => $username,
                'password' => Hash::make($password),
            ],
        );

        if ($user->username !== $username) {
            throw new RuntimeException(
                "The configured admin email {$email} already belongs to a different username.",
            );
        }

        $role = Role::query()
            ->where('guard_name', 'web')
            ->where('name', 'Admin Flame Laminate')
            ->firstOrFail();

        $user->syncRoles([$role]);
    }
}
