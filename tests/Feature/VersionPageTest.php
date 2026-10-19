<?php

namespace Tests\Feature;

use App\Http\Controllers\VersionController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class VersionPageTest extends TestCase
{
    public function test_version_route_is_protected_by_the_view_permission(): void
    {
        $route = app('router')->getRoutes()->getByName('settings.version');

        $this->assertContains('permission:version.view', $route->gatherMiddleware());
    }

    public function test_non_admin_does_not_receive_system_information(): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('hasRole')->with('Admin')->once()->andReturn(false);
        $this->actingAs($user);

        $view = app(VersionController::class)->index();

        $this->assertInstanceOf(View::class, $view);
        $this->assertArrayNotHasKey('systemInfo', $view->getData());
    }

    public function test_admin_receives_only_the_expected_system_information(): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('hasRole')->with('Admin')->once()->andReturn(true);
        DB::shouldReceive('selectOne')
            ->once()
            ->with('select version() as version')
            ->andThrow(new RuntimeException('Database version is unavailable.'));
        $this->actingAs($user);

        $view = app(VersionController::class)->index();
        $systemInfo = $view->getData()['systemInfo'];

        $this->assertSame([
            'laravel',
            'php',
            'database',
            'environment',
            'timezone',
        ], array_keys($systemInfo));
        $this->assertSame(app()->version(), $systemInfo['laravel']);
        $this->assertSame(PHP_VERSION, $systemInfo['php']);
        $this->assertSame(config('app.env'), $systemInfo['environment']);
        $this->assertSame(config('app.timezone'), $systemInfo['timezone']);
        $this->assertStringContainsString('Tidak tersedia', $systemInfo['database']);
    }
}
