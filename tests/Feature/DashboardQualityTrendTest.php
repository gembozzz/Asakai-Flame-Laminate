<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Http\Requests\QualityTrendRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DashboardQualityTrendTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        Schema::create('internal_rejects', function (Blueprint $table): void {
            $table->id();
            $table->date('finding_date');
            $table->string('defect_type')->nullable();
            $table->double('defect_qty');
            $table->string('production_type')->default('regular');
            $table->unsignedBigInteger('id_barang')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->text('notes')->nullable();
            foreach (['item_customer', 'item_model', 'item_fabric_code', 'item_fabric', 'item_color', 'item_foam', 'item_ft', 'item_backing', 'item_wip_code'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('outflow_defects', function (Blueprint $table): void {
            $table->id();
            $table->date('finding_date');
            $table->string('defect_type')->nullable();
            $table->double('defect_qty');
            $table->string('production_type')->default('regular');
            $table->unsignedBigInteger('id_barang')->nullable();
            foreach (['item_customer', 'item_model', 'item_fabric_code', 'item_fabric', 'item_color', 'item_foam', 'item_ft', 'item_backing', 'item_wip_code', 'location', 'notes'] as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Schema::dropIfExists('defect_photos');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('outflow_defects');
        Schema::dropIfExists('internal_rejects');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_daily_and_weekly_periods_include_calendar_buckets_and_exclude_future_values(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-11 10:00:00', 'Asia/Jakarta'));
        DB::table('internal_rejects')->insert([
            ['finding_date' => '2026-10-01', 'defect_type' => 'curl', 'defect_qty' => 2],
            ['finding_date' => '2026-10-11', 'defect_type' => 'curl', 'defect_qty' => 5],
            ['finding_date' => '2026-11-01', 'defect_type' => 'curl', 'defect_qty' => 1],
            ['finding_date' => '2026-11-02', 'defect_type' => 'curl', 'defect_qty' => 151],
            ['finding_date' => '2026-11-03', 'defect_type' => 'curl', 'defect_qty' => 509],
            ['finding_date' => '2026-11-05', 'defect_type' => 'curl', 'defect_qty' => 13.2],
            ['finding_date' => '2026-11-06', 'defect_type' => 'curl', 'defect_qty' => 16],
            ['finding_date' => '2026-11-08', 'defect_type' => 'curl', 'defect_qty' => 3],
            ['finding_date' => '2026-11-09', 'defect_type' => 'curl', 'defect_qty' => 30.5],
            ['finding_date' => '2026-11-12', 'defect_type' => 'curl', 'defect_qty' => 99],
            ['finding_date' => '2026-11-29', 'defect_type' => 'curl', 'defect_qty' => 100],
        ]);

        $daily = $this->trend(['compare' => '1']);
        $this->assertSame(range(1, 30), array_map('intval', $daily['labels']));
        $this->assertSame(30, count($daily['series'][0]['values']));
        $this->assertSame([1, 151, 509, 0, 13.2, 16, 0, 3, 30.5, 0, 0], array_slice($daily['series'][0]['values'], 0, 11));
        $this->assertSame(array_fill(0, 19, null), array_slice($daily['series'][0]['values'], 11));
        $this->assertEquals(723.7, $daily['summary']['total']);
        $this->assertEquals(
            DB::table('internal_rejects')->whereBetween('finding_date', ['2026-11-01', '2026-11-11'])->sum('defect_qty'),
            $daily['summary']['total']
        );
        $this->assertSame(11, $daily['summary']['running_buckets']);
        $this->assertEqualsWithDelta(723.7 / 11, $daily['summary']['average'], 0.0001);
        $this->assertSame('Bulan lalu', $daily['compare_label']);
        $this->assertTrue($daily['compare_available']);
        $this->assertEquals([2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 5], array_slice($daily['values_previous'], 0, 11));

        $weekly = $this->trend(['period' => 'weekly', 'compare' => '1']);
        $this->assertSame(['W1', 'W2', 'W3', 'W4', 'W5'], $weekly['labels']);
        $this->assertSame('W2 (8-14 Nov 2026)', $weekly['tooltips'][1]);
        $this->assertSame(['2026-11-22', '2026-11-28'], $weekly['bucket_ranges'][3]);
        $this->assertSame(['2026-11-29', '2026-11-30'], $weekly['bucket_ranges'][4]);
        $this->assertEquals([690.2, 33.5, null, null, null], $weekly['series'][0]['values']);
        $this->assertEquals(723.7, $weekly['summary']['total']);
        $this->assertEquals(array_sum(array_filter($weekly['series'][0]['values'], 'is_numeric')), $weekly['summary']['total']);
        $this->assertEquals(
            DB::table('internal_rejects')->whereBetween('finding_date', ['2026-11-01', '2026-11-11'])->sum('defect_qty'),
            $weekly['summary']['total']
        );

        $monthly = $this->trend(['period' => 'monthly', 'year' => 2026]);
        $this->assertEquals(730.7, $monthly['summary']['total']);
        $this->assertEquals(
            DB::table('internal_rejects')->whereBetween('finding_date', ['2026-01-01', '2026-11-11'])->sum('defect_qty'),
            $monthly['summary']['total']
        );

        $yearly = $this->trend([
            'period' => 'yearly',
            'year_from' => 2026,
            'year_to' => 2026,
        ]);
        $this->assertEquals(730.7, $yearly['summary']['total']);
        $this->assertEquals(
            DB::table('internal_rejects')->whereBetween('finding_date', ['2026-01-01', '2026-11-11'])->sum('defect_qty'),
            $yearly['summary']['total']
        );
    }

    public function test_daily_buckets_follow_leap_and_non_leap_february(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-11 10:00:00', 'Asia/Jakarta'));
        $leap = $this->trend(['year' => 2024, 'month' => 2]);
        $nonLeap = $this->trend(['year' => 2025, 'month' => 2]);
        $leapWeeks = $this->trend(['period' => 'weekly', 'year' => 2024, 'month' => 2]);
        $nonLeapWeeks = $this->trend(['period' => 'weekly', 'year' => 2025, 'month' => 2]);

        $this->assertCount(29, $leap['labels']);
        $this->assertSame('29', $leap['labels'][28]);
        $this->assertCount(28, $nonLeap['labels']);
        $this->assertCount(5, $leapWeeks['labels']);
        $this->assertCount(4, $nonLeapWeeks['labels']);
    }

    public function test_monthly_period_has_twelve_buckets_and_year_comparison(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-11 10:00:00', 'Asia/Jakarta'));
        DB::table('internal_rejects')->insert([
            ['finding_date' => '2025-01-01', 'defect_type' => 'curl', 'defect_qty' => 2],
            ['finding_date' => '2025-11-01', 'defect_type' => 'curl', 'defect_qty' => 3],
            ['finding_date' => '2026-01-01', 'defect_type' => 'curl', 'defect_qty' => 1],
            ['finding_date' => '2026-11-11', 'defect_type' => 'curl', 'defect_qty' => 4],
            ['finding_date' => '2026-12-01', 'defect_type' => 'curl', 'defect_qty' => 99],
        ]);

        $result = $this->trend(['period' => 'monthly', 'year' => 2026, 'compare' => '1']);
        $this->assertSame(['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'], $result['labels']);
        $this->assertSame('Januari 2026', $result['tooltips'][0]);
        $this->assertCount(12, $result['series'][0]['values']);
        $this->assertSame(4, $result['series'][0]['values'][10]);
        $this->assertNull($result['series'][0]['values'][11]);
        $this->assertEquals(5, $result['summary']['total']);
        $this->assertEquals(
            DB::table('internal_rejects')->whereBetween('finding_date', ['2026-01-01', '2026-11-11'])->sum('defect_qty'),
            $result['summary']['total']
        );
        $this->assertSame(11, $result['summary']['running_buckets']);
        $this->assertEqualsWithDelta(5 / 11, $result['summary']['average'], 0.0001);
        $this->assertSame('Tahun lalu', $result['compare_label']);
        $this->assertEquals([2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 3, 0], $result['values_previous']);
        $this->assertSame('Januari - Desember 2026 · per bulan', $result['subtitle']);
    }

    public function test_yearly_period_defaults_to_first_data_year_and_accepts_single_year(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-11 10:00:00', 'Asia/Jakarta'));
        DB::table('internal_rejects')->insert([
            ['finding_date' => '2019-04-02', 'defect_type' => 'curl', 'defect_qty' => 3],
            ['finding_date' => '2025-06-02', 'defect_type' => 'curl', 'defect_qty' => 5],
            ['finding_date' => '2026-11-02', 'defect_type' => 'curl', 'defect_qty' => 7],
        ]);

        $default = $this->trend(['period' => 'yearly']);
        $this->assertSame(2019, $default['year_from']);
        $this->assertSame(2026, $default['year_to']);
        $this->assertSame('2019', $default['labels'][0]);
        $this->assertSame('2026', $default['labels'][7]);
        $this->assertSame('2019 - 2026 · per tahun', $default['subtitle']);
        $this->assertEquals(15, $default['summary']['total']);
        $this->assertEquals(
            DB::table('internal_rejects')->whereBetween('finding_date', ['2019-01-01', '2026-11-11'])->sum('defect_qty'),
            $default['summary']['total']
        );

        $single = $this->trend([
            'period' => 'yearly',
            'year_from' => 2026,
            'year_to' => 2026,
            'compare' => '1',
        ]);
        $this->assertSame(['2026'], $single['labels']);
        $this->assertTrue($single['compare_available']);
        $this->assertEquals([5], $single['values_previous']);
        $this->assertEquals([7], $single['series'][0]['values']);
        $this->assertNull($single['summary']['trend']['percent']);
    }

    public function test_multi_defect_summary_and_missing_comparison_data_are_reported(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-11 10:00:00', 'Asia/Jakarta'));
        DB::table('internal_rejects')->insert([
            ['finding_date' => '2026-11-01', 'defect_type' => 'curl', 'defect_qty' => 1],
            ['finding_date' => '2026-11-08', 'defect_type' => 'deform', 'defect_qty' => 5],
        ]);

        $result = $this->trend([
            'period' => 'weekly',
            'types' => ['Deform', ' CURL '],
            'compare' => '0',
        ]);
        $this->assertSame(['deform', 'curl'], array_column($result['series'], 'type'));
        $this->assertEquals(6, $result['summary']['total']);
        $this->assertSame('W2', $result['summary']['peak']['label']);
        $this->assertSame('W2 (8-14 Nov 2026)', $result['summary']['peak']['tooltip']);
        $this->assertEquals(['percent' => 400, 'direction' => 'up'], $result['summary']['trend']);
        $this->assertFalse($result['compare_available']);
        $this->assertArrayNotHasKey('values_previous', $result);
    }

    public function test_external_source_reads_outflow_defect_table(): void
    {
        DB::table('outflow_defects')->insert([
            ['finding_date' => '2026-11-03', 'defect_type' => 'crack', 'defect_qty' => 6],
        ]);
        DB::table('internal_rejects')->insert([
            ['finding_date' => '2026-11-03', 'defect_type' => 'crack', 'defect_qty' => 99],
        ]);

        $result = $this->trend(['source' => 'external', 'types' => ['crack']]);

        $this->assertEquals(6, $result['summary']['total']);
        $this->assertEquals(6, $result['series'][0]['values'][2]);
    }

    public function test_trend_uses_one_aggregate_query_and_type_options_are_sorted(): void
    {
        DB::table('internal_rejects')->insert([
            ['finding_date' => '2026-11-01', 'defect_type' => ' Curl ', 'defect_qty' => 2],
            ['finding_date' => '2026-11-02', 'defect_type' => 'curl', 'defect_qty' => 3],
            ['finding_date' => '2026-11-01', 'defect_type' => 'deform', 'defect_qty' => 8],
            ['finding_date' => '2026-11-01', 'defect_type' => 'dirty', 'defect_qty' => 4],
        ]);

        $selects = 0;
        DB::listen(function ($query) use (&$selects): void {
            if (str_starts_with(strtolower(ltrim($query->sql)), 'select') &&
                str_contains($query->sql, 'internal_rejects')) {
                $selects++;
            }
        });
        $this->trend(['types' => ['curl', 'deform', 'dirty']]);
        $this->assertSame(1, $selects);

        $types = app(DashboardController::class)->qualityTrendTypes(Request::create('/dashboard/quality/trend/types', 'GET', [
            'source' => 'internal',
            'start' => '2026-11-01',
            'end' => '2026-11-30',
        ]))->getData(true);
        $this->assertSame(['deform', 'curl', 'dirty'], array_column($types['types'], 'type'));
        $this->assertEquals([8, 5, 4], array_column($types['types'], 'total'));
    }

    public function test_invalid_period_combinations_sources_types_and_compare_are_rejected(): void
    {
        $base = [
            'source' => 'internal',
            'period' => 'daily',
            'year' => 2026,
            'month' => 1,
            'types' => ['curl'],
        ];

        $this->assertTrendValidation(array_replace($base, ['types' => array_fill(0, 7, 'curl')]));
        $this->assertTrendValidation(array_replace($base, ['source' => 'other']));
        $this->assertTrendValidation([
            'source' => 'internal',
            'period' => 'daily',
            'year' => 2026,
            'month' => null,
            'types' => ['curl'],
        ]);
        $this->assertTrendValidation(array_replace($base, ['period' => 'monthly', 'month' => 1]));
        $this->assertTrendValidation(array_replace($base, [
            'period' => 'yearly',
            'year_from' => 2026,
        ]));
        $this->assertTrendValidation(array_replace($base, [
            'period' => 'yearly',
            'year_from' => 2026,
            'year_to' => 2025,
        ]));
        $this->assertTrendValidation(array_replace($base, [
            'types' => ['curl', 'deform'],
            'compare' => true,
        ]));
        $this->assertTrendValidation(array_replace($base, ['start' => '2026-01-01']));
        $this->assertPhotoValidation(['start' => '2026-11-01']);
    }

    public function test_trend_photos_filter_by_bucket_and_types_paginate_records_once_and_keep_trial_rows(): void
    {
        Schema::create('item_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('id_barang')->nullable();
            foreach (['customer', 'model', 'fabric_code', 'fabric', 'color', 'foam', 'ft', 'backing', 'wip_code'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('nik')->nullable();
            $table->string('employee_name')->nullable();
            $table->string('departement')->nullable();
        });
        Schema::create('defect_photos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('internal_reject_id')->nullable();
            $table->unsignedBigInteger('outflow_defect_id')->nullable();
            $table->string('path');
        });
        DB::table('internal_rejects')->insert([
            [
                'id' => 1,
                'finding_date' => '2026-11-03',
                'defect_type' => ' Curl ',
                'defect_qty' => 4,
                'production_type' => 'trial',
                'id_barang' => null,
                'employee_id' => null,
                'notes' => 'Perlu diperiksa ulang',
            ],
            [
                'id' => 2,
                'finding_date' => '2026-11-02',
                'defect_type' => 'curl',
                'defect_qty' => 2,
                'production_type' => 'regular',
                'id_barang' => null,
                'employee_id' => null,
                'notes' => null,
            ],
            [
                'id' => 3,
                'finding_date' => '2026-11-03',
                'defect_type' => 'deform',
                'defect_qty' => 7,
                'production_type' => 'regular',
                'id_barang' => null,
                'employee_id' => null,
                'notes' => null,
            ],
            [
                'id' => 4,
                'finding_date' => '2026-10-31',
                'defect_type' => 'curl',
                'defect_qty' => 9,
                'production_type' => 'regular',
                'id_barang' => null,
                'employee_id' => null,
                'notes' => null,
            ],
        ]);
        DB::table('defect_photos')->insert([
            ['internal_reject_id' => 1, 'path' => 'trial-1.jpg'],
            ['internal_reject_id' => 1, 'path' => 'trial-2.jpg'],
            ['internal_reject_id' => 2, 'path' => 'curl-2.jpg'],
            ['internal_reject_id' => 3, 'path' => 'deform.jpg'],
            ['internal_reject_id' => 4, 'path' => 'outside-range.jpg'],
        ]);

        $firstPage = $this->photos(['offset' => 0, 'limit' => 1]);
        $this->assertSame(2, $firstPage['total']);
        $this->assertCount(1, $firstPage['items']);
        $this->assertSame('trial', $firstPage['items'][0]['production_type']);
        $this->assertSame('curl', strtolower(trim($firstPage['items'][0]['defect_type'])));
        $this->assertCount(2, $firstPage['items'][0]['photos']);
        $this->assertSame('Perlu diperiksa ulang', $firstPage['items'][0]['notes']);

        $secondPage = $this->photos(['offset' => 1, 'limit' => 1]);
        $this->assertSame(2, $secondPage['total']);
        $this->assertCount(1, $secondPage['items']);
        $this->assertSame('02 Nov 2026', $secondPage['items'][0]['finding_date']);
    }

    public function test_user_without_dashboard_permission_cannot_call_trend_endpoint(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->nullable();
            $table->string('photo')->nullable();
            $table->string('remember_token', 100)->nullable();
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::query()->create([
            'name' => 'Dashboard viewer without access',
            'email' => 'viewer@example.test',
            'password' => 'password',
        ]);

        $this->actingAs($user)
            ->getJson(route('dashboard.quality.trend', [
                'source' => 'internal',
                'period' => 'daily',
                'year' => 2026,
                'month' => 11,
                'types' => ['curl'],
            ]))
            ->assertForbidden();

        $this->actingAs($user)
            ->getJson(route('dashboard.quality.trend.types', [
                'source' => 'internal',
                'start' => '2026-11-01',
                'end' => '2026-11-02',
            ]))
            ->assertForbidden();

        $this->withoutMiddleware();
        $this->getJson(route('dashboard.quality.trend', [
            'source' => 'internal',
            'period' => 'daily',
            'year' => 2026,
            'month' => 11,
            'types' => array_fill(0, 7, 'curl'),
        ]))->assertUnprocessable();
    }

    private function trend(array $overrides): array
    {
        $defaults = [
            'source' => 'internal',
            'period' => 'daily',
            'year' => 2026,
            'month' => 11,
            'types' => ['curl'],
        ];
        $parameters = array_replace($defaults, $overrides);
        if ($parameters['period'] === 'monthly' && !array_key_exists('month', $overrides)) {
            unset($parameters['month']);
        }
        if ($parameters['period'] === 'yearly') {
            if (!array_key_exists('year', $overrides)) {
                unset($parameters['year']);
            }
            if (!array_key_exists('month', $overrides)) {
                unset($parameters['month']);
            }
        }
        $request = QualityTrendRequest::create(
            '/dashboard/quality/trend',
            'GET',
            $parameters
        );
        $request->setContainer($this->app);
        $request->setRedirector($this->app['redirect']);
        $request->validateResolved();

        return app(DashboardController::class)
            ->qualityTrend($request)
            ->getData(true);
    }

    private function photos(array $overrides): array
    {
        $defaults = [
            'source' => 'internal',
            'start' => '2026-11-02',
            'end' => '2026-11-03',
            'types' => ['curl'],
            'limit' => 12,
            'offset' => 0,
        ];

        return app(DashboardController::class)
            ->photos(Request::create('/dashboard/photos', 'GET', array_replace($defaults, $overrides)))
            ->getData(true);
    }

    private function assertTrendValidation(array $parameters): void
    {
        try {
            $this->trend($parameters);
            $this->fail('Expected trend validation to reject invalid parameters.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
    }

    private function assertPhotoValidation(array $parameters): void
    {
        try {
            app(DashboardController::class)->photos(Request::create('/dashboard/photos', 'GET', $parameters));
            $this->fail('Expected photo range validation to reject incomplete parameters.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
    }
}
