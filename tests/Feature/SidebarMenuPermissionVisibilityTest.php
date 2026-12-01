<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SidebarMenuPermissionVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_sidebar_hides_menu_groups_without_any_visible_items(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('version.view', 'web'));

        $response = $this->actingAs($user)->get(route('settings.version'));

        $response->assertOk()
            ->assertSee('>Setting</span>', false)
            ->assertDontSee('DASHBOARD</span>', false)
            ->assertDontSee('MASTER</span>', false)
            ->assertDontSee('ASAKAI</span>', false)
            ->assertDontSee('PLANNING &amp;', false)
            ->assertDontSee('QUALITY</span>', false)
            ->assertDontSee('REPORT</span>', false);
    }

    public function test_page_title_uses_page_name_and_smartflame_brand(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('role.view', 'web'));

        $this->actingAs($user)
            ->get(route('role.index'))
            ->assertOk()
            ->assertSee('<title>Role &amp; Permission | Smartflame</title>', false)
            ->assertDontSee('&amp;amp;', false);
    }
}
