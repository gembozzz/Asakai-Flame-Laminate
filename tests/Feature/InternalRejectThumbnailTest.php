<?php

namespace Tests\Feature;

use App\Http\Controllers\InternalRejectController;
use App\Exports\QualityInternalExport;
use App\Models\User;
use App\Services\ImageUploadService;
use App\Services\InternalRejectColumnFilter;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class InternalRejectThumbnailTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('employee_name');
            $table->string('employee_photo')->nullable();
        });
        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            $table->string('customer')->nullable();
            $table->string('model')->nullable();
            $table->string('fabric_code')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('ft')->nullable();
            $table->string('foam')->nullable();
            $table->string('backing')->nullable();
            $table->string('wip_code')->nullable();
        });
        Schema::create('internal_rejects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('id_barang')->nullable();
            $table->string('production_type', 10)->default('regular');
            $table->string('item_customer')->nullable();
            $table->string('item_model')->nullable();
            $table->string('item_fabric_code')->nullable();
            $table->string('item_fabric')->nullable();
            $table->string('item_color')->nullable();
            $table->string('item_ft')->nullable();
            $table->string('item_foam')->nullable();
            $table->string('item_backing')->nullable();
            $table->string('item_wip_code')->nullable();
            $table->date('lot_production')->nullable();
            $table->date('finding_date');
            $table->string('defect_type');
            $table->double('defect_qty');
            $table->string('defect_photo')->nullable();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('defect_photos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('internal_reject_id')->nullable();
            $table->unsignedBigInteger('outflow_defect_id')->nullable();
            $table->string('path');
            $table->timestamps();
        });

        Storage::fake('public');
        $this->user = User::query()->create([
            'name' => 'Reject Operator',
            'email' => 'reject@example.test',
            'password' => 'password',
        ]);
        Auth::setUser($this->user);

        DB::table('employees')->insert([
            'id' => 1,
            'employee_name' => 'Reject Employee',
        ]);
        DB::table('item_masters')->insert([
            'id_barang' => '12345',
            'customer' => 'Customer A',
            'model' => 'Model A',
            'fabric' => 'Fabric A',
        ]);
    }

    protected function tearDown(): void
    {
        Auth::forgetGuards();
        Schema::dropIfExists('defect_photos');
        Schema::dropIfExists('internal_rejects');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_create_and_edit_uploads_store_a_small_thumbnail_alongside_each_original(): void
    {
        $original = UploadedFile::fake()->image('reject.jpg', 640, 480);
        $storeRequest = Request::create('/internal-reject', 'POST', $this->validPayload(), [], [
            'defect_photos' => [$original],
        ]);
        $storeRequest->setUserResolver(fn (): User => $this->user);

        app(InternalRejectController::class)->store(
            $storeRequest,
            app(ImageUploadService::class),
            app(\App\Services\QualityProductionSpecification::class),
        );

        $record = DB::table('internal_rejects')->sole();
        $originalPath = $record->defect_photo;
        $thumbnailPath = app(ImageUploadService::class)->thumbnailPath($originalPath);
        $disk = Storage::disk('public');

        $this->assertTrue($disk->exists($originalPath));
        $this->assertTrue($disk->exists($thumbnailPath));
        $this->assertLessThanOrEqual(160, max(getimagesize($disk->path($thumbnailPath))[0], getimagesize($disk->path($thumbnailPath))[1]));

        $updatedPhoto = UploadedFile::fake()->image('updated.jpg', 500, 300);
        $updateRequest = Request::create('/internal-reject/' . $record->id, 'PUT', $this->validPayload(), [], [
            'defect_photos' => [$updatedPhoto],
        ]);
        $updateRequest->setUserResolver(fn (): User => $this->user);

        app(InternalRejectController::class)->update(
            $updateRequest,
            \App\Models\InternalReject::query()->findOrFail($record->id),
            app(ImageUploadService::class),
            app(\App\Services\QualityProductionSpecification::class),
        );

        $updatedRecord = DB::table('internal_rejects')->where('id', $record->id)->first();
        $updatedThumbnail = app(ImageUploadService::class)->thumbnailPath($updatedRecord->defect_photo);
        $this->assertTrue($disk->exists($updatedRecord->defect_photo));
        $this->assertTrue($disk->exists($updatedThumbnail));
        $this->assertDatabaseCount('defect_photos', 2);
    }

    public function test_location_is_persisted_when_internal_reject_is_created_and_updated(): void
    {
        $payload = $this->validPayload();
        $payload['location'] = 'Assembly Line A';
        $storeRequest = Request::create('/internal-reject', 'POST', $payload);
        $storeRequest->setUserResolver(fn (): User => $this->user);

        app(InternalRejectController::class)->store(
            $storeRequest,
            app(ImageUploadService::class),
            app(\App\Services\QualityProductionSpecification::class),
        );

        $record = \App\Models\InternalReject::query()->sole();
        $this->assertSame('Assembly Line A', $record->location);

        $payload['location'] = 'Packing Area';
        $updateRequest = Request::create('/internal-reject/' . $record->id, 'PUT', $payload);
        $updateRequest->setUserResolver(fn (): User => $this->user);

        app(InternalRejectController::class)->update(
            $updateRequest,
            $record,
            app(ImageUploadService::class),
            app(\App\Services\QualityProductionSpecification::class),
        );

        $this->assertDatabaseHas('internal_rejects', [
            'id' => $record->id,
            'location' => 'Packing Area',
        ]);
    }

    public function test_location_cannot_exceed_the_database_column_length(): void
    {
        $payload = $this->validPayload();
        $payload['location'] = str_repeat('L', 256);
        $request = Request::create('/internal-reject', 'POST', $payload);
        $request->setUserResolver(fn (): User => $this->user);

        $this->expectException(ValidationException::class);

        app(InternalRejectController::class)->store(
            $request,
            app(ImageUploadService::class),
            app(\App\Services\QualityProductionSpecification::class),
        );
    }

    public function test_server_side_data_search_order_date_filter_and_route_permission_are_preserved(): void
    {
        $this->createReject('2026-10-01', 'DEFECT-A');
        $this->createReject('2026-10-03', 'DEFECT-B', null, 1, 'Existing internal note');
        $this->createReject('2026-10-04', 'DEFECT-C');

        $request = Request::create('/internal-reject/data', 'GET', [
            'draw' => 4,
            'start' => 0,
            'length' => 1,
            'search' => ['value' => 'DEFECT'],
            'order' => [['column' => 2, 'dir' => 'asc']],
            'start_date' => '2026-10-02',
            'end_date' => '2026-10-04',
        ]);
        $request->setUserResolver(fn (): object => new class
        {
            public function can(string $permission): bool
            {
                return true;
            }
        });

        $response = app(InternalRejectController::class)->data(
            $request,
            app(ImageUploadService::class),
            app(InternalRejectColumnFilter::class),
        );
        $payload = $response->getData(true);

        $this->assertSame(4, $payload['draw']);
        $this->assertSame(2, $payload['recordsTotal']);
        $this->assertSame(2, $payload['recordsFiltered']);
        $this->assertCount(1, $payload['data']);
        $this->assertSame('2026-10-03', html_entity_decode($payload['data'][0]['finding_date']));
        preg_match('/data-datatable-edit-payload="([^"]+)"/', $payload['data'][0]['actions'], $payloadMatch);
        $editPayload = json_decode(html_entity_decode($payloadMatch[1]), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Existing internal note', $editPayload['notes']);
        $this->assertStringContainsString('</button> <form', $payload['data'][0]['actions']);
        $this->assertStringContainsString('M19.3028', $payload['data'][0]['actions']);
        $this->assertStringNotContainsString('M12 20h9', $payload['data'][0]['actions']);

        $route = Route::getRoutes()->getByName('internal-reject.data');
        $this->assertNotNull($route);
        $this->assertContains('permission:internal-reject.view', $route->gatherMiddleware());
    }

    public function test_server_side_data_applies_column_filters_and_option_values_cascade(): void
    {
        $this->createReject('2026-10-01', 'DEFECT-A', null, 0);
        $this->createReject('2026-10-02', 'DEFECT-B', 'reject.jpg');

        $request = Request::create('/internal-reject/data', 'GET', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'filters' => ['defect_type' => ['DEFECT-B']],
        ]);
        $request->setUserResolver(fn (): object => new class
        {
            public function can(string $permission): bool
            {
                return true;
            }
        });

        $payload = app(InternalRejectController::class)
            ->data($request, app(ImageUploadService::class), app(InternalRejectColumnFilter::class))
            ->getData(true);

        $this->assertSame(2, $payload['recordsTotal']);
        $this->assertSame(1, $payload['recordsFiltered']);
        $this->assertSame('DEFECT-B', html_entity_decode($payload['data'][0]['defect_type']));

        $filter = app(InternalRejectColumnFilter::class);
        $query = \App\Models\InternalReject::query();
        $filter->applyFilters($query, ['defect_type' => ['DEFECT-B']]);
        $options = $filter->options($query, 'defect_type');
        $this->assertSame(['DEFECT-B'], array_column($options['values'], 'value'));

        $quantityOptions = $filter->options(\App\Models\InternalReject::query(), 'defect_qty');
        $this->assertSame(['0', '1'], array_column($quantityOptions['values'], 'value'));
        $this->assertNotContains(InternalRejectColumnFilter::EMPTY_VALUE, array_column($quantityOptions['values'], 'value'));

        $photoOptions = $filter->options(\App\Models\InternalReject::query(), 'photos', 'tidak');
        $this->assertSame([InternalRejectColumnFilter::NO_PHOTOS], array_column($photoOptions['values'], 'value'));

        $optionsRoute = app('router')->getRoutes()->getByName('internal-reject.filter-options');
        $this->assertNotNull($optionsRoute);
        $this->assertContains('permission:internal-reject.view', $optionsRoute->gatherMiddleware());
    }

    public function test_column_filters_combine_with_global_search_and_date_filter_and_export(): void
    {
        $this->createReject('2026-10-01', 'DEFECT-A');
        $this->createReject('2026-10-02', 'DEFECT-B');
        $this->createReject('2026-10-03', 'DEFECT-C');

        $request = Request::create('/internal-reject/data', 'GET', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => 'DEFECT-C'],
            'start_date' => '2026-10-02',
            'end_date' => '2026-10-03',
            'filters' => ['defect_type' => ['DEFECT-B', 'DEFECT-C']],
        ]);
        $request->setUserResolver(fn (): object => new class
        {
            public function can(string $permission): bool
            {
                return true;
            }
        });

        $payload = app(InternalRejectController::class)
            ->data($request, app(ImageUploadService::class), app(InternalRejectColumnFilter::class))
            ->getData(true);

        $this->assertSame(2, $payload['recordsTotal']);
        $this->assertSame(1, $payload['recordsFiltered']);
        $this->assertSame('DEFECT-C', html_entity_decode($payload['data'][0]['defect_type']));

        $export = new QualityInternalExport(
            '2026-10-02',
            '2026-10-03',
            'Tester',
            CarbonImmutable::now('Asia/Jakarta'),
            true,
            ['defect_type' => ['DEFECT-B', 'DEFECT-C']],
            'DEFECT-C',
            app(InternalRejectColumnFilter::class),
        );
        $this->assertSame(['DEFECT-C'], $export->query()->pluck('defect_type')->all());
    }

    public function test_server_side_data_rejects_column_filters_outside_the_whitelist(): void
    {
        $request = Request::create('/internal-reject/data', 'GET', [
            'filters' => ['unapproved_column' => ['value']],
        ]);

        $this->expectException(ValidationException::class);

        app(InternalRejectController::class)->data(
            $request,
            app(ImageUploadService::class),
            app(InternalRejectColumnFilter::class),
        );
    }

    public function test_table_photo_falls_back_to_original_when_thumbnail_is_missing(): void
    {
        $originalPath = 'internal-rejects/original.jpg';
        $image = UploadedFile::fake()->image('original.jpg', 640, 480);
        Storage::disk('public')->put(
            $originalPath,
            file_get_contents($image->getRealPath()),
        );
        $this->createReject('2026-10-01', 'DEFECT-A', $originalPath);

        $request = Request::create('/internal-reject/data', 'GET', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]);
        $request->setUserResolver(fn (): object => new class
        {
            public function can(string $permission): bool
            {
                return true;
            }
        });

        $payload = app(InternalRejectController::class)
            ->data($request, app(ImageUploadService::class), app(InternalRejectColumnFilter::class))
            ->getData(true);
        $photoHtml = $payload['data'][0]['photos'];
        $thumbnailUrl = asset('storage/' . app(ImageUploadService::class)->thumbnailPath($originalPath));
        $originalUrl = asset('storage/' . $originalPath);

        $this->assertStringContainsString('src="' . $thumbnailUrl . '"', $photoHtml);
        $this->assertStringContainsString('href="' . $originalUrl . '"', $photoHtml);
        $this->assertStringContainsString('this.src=this.parentElement.href', $photoHtml);
        $this->assertFalse(Storage::disk('public')->exists(
            app(ImageUploadService::class)->thumbnailPath($originalPath),
        ));
    }

    public function test_thumbnail_command_reports_missing_and_corrupt_files(): void
    {
        $missingPath = 'internal-rejects/missing.jpg';
        $corruptPath = 'internal-rejects/corrupt.jpg';
        Storage::disk('public')->put($corruptPath, 'not an image');
        $this->createReject('2026-10-01', 'DEFECT-A', $missingPath);
        $this->createReject('2026-10-02', 'DEFECT-B', $corruptPath);

        $this->artisan('internal-reject:make-thumbnails')
            ->expectsOutputToContain("File asli tidak ditemukan: {$missingPath}")
            ->expectsOutputToContain("Thumbnail dilewati: {$corruptPath}")
            ->expectsOutputToContain('File asli tidak ditemukan: 1')
            ->expectsOutputToContain('File rusak / gagal diproses: 1')
            ->assertExitCode(Command::SUCCESS);
        $this->assertFalse(Storage::disk('public')->exists(app(ImageUploadService::class)->thumbnailPath($corruptPath)));
    }

    public function test_thumbnail_command_dry_run_is_read_only_and_repeated_runs_are_idempotent(): void
    {
        $image = UploadedFile::fake()->image('source.jpg', 640, 320);
        $originalPath = 'internal-rejects/source.jpg';
        $corruptPath = 'internal-rejects/corrupt.jpg';
        $disk = Storage::disk('public');
        $disk->put($originalPath, file_get_contents($image->getRealPath()));
        $disk->put($corruptPath, 'not an image');
        $this->createReject('2026-10-01', 'DEFECT-A', $originalPath);
        $this->createReject('2026-10-02', 'DEFECT-B', $corruptPath);

        $thumbnailPath = app(ImageUploadService::class)->thumbnailPath($originalPath);
        $this->artisan('internal-reject:make-thumbnails', ['--dry-run' => true])
            ->expectsOutputToContain('Akan dibuat / dibuat: 1')
            ->expectsOutputToContain('File rusak / gagal diproses: 1')
            ->assertExitCode(Command::SUCCESS);
        $this->assertTrue($disk->exists($originalPath));
        $this->assertFalse($disk->exists($thumbnailPath));
        $this->assertTrue($disk->exists($corruptPath));
        $this->assertFalse($disk->exists(app(ImageUploadService::class)->thumbnailPath($corruptPath)));

        $this->artisan('internal-reject:make-thumbnails')
            ->expectsOutputToContain('Akan dibuat / dibuat: 1')
            ->assertExitCode(Command::SUCCESS);
        $this->assertTrue($disk->exists($thumbnailPath));
        $thumbnailHash = hash('sha256', $disk->get($thumbnailPath));
        $this->assertLessThanOrEqual(160, max(getimagesize($disk->path($thumbnailPath))[0], getimagesize($disk->path($thumbnailPath))[1]));

        $this->artisan('internal-reject:make-thumbnails')
            ->expectsOutputToContain('Sudah tersedia: 1')
            ->assertExitCode(Command::SUCCESS);
        $this->assertSame($thumbnailHash, hash('sha256', $disk->get($thumbnailPath)));
        $this->assertTrue($disk->exists($originalPath));
    }

    private function validPayload(): array
    {
        return [
            'production_type' => 'regular',
            'employee_id' => 1,
            'id_barang' => '12345',
            'lot_production' => '2026-10-01',
            'finding_date' => '2026-10-20',
            'defect_type' => 'curl',
            'defect_qty' => '1',
            'location' => 'Line 1',
            'notes' => '',
        ];
    }

    private function createReject(
        string $findingDate,
        string $defectType,
        ?string $photoPath = null,
        float $defectQty = 1,
        ?string $notes = null,
    ): void
    {
        $id = DB::table('internal_rejects')->insertGetId([
            'user_id' => $this->user->id,
            'employee_id' => 1,
            'id_barang' => '12345',
            'lot_production' => $findingDate,
            'finding_date' => $findingDate,
            'defect_type' => $defectType,
            'defect_qty' => $defectQty,
            'defect_photo' => $photoPath,
            'notes' => $notes,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($photoPath !== null) {
            DB::table('defect_photos')->insert([
                'internal_reject_id' => $id,
                'path' => $photoPath,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
