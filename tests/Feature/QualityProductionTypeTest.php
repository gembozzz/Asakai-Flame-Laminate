<?php

namespace Tests\Feature;

use App\Exports\QualityExternalExport;
use App\Exports\QualityInternalExport;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InternalRejectController;
use App\Http\Controllers\OutflowDefectController;
use App\Models\ItemMaster;
use App\Models\User;
use App\Services\ImageUploadService;
use App\Services\InternalRejectColumnFilter;
use App\Services\QualityProductionSpecification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class QualityProductionTypeTest extends TestCase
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
            $table->string('nik')->nullable();
            $table->string('departement')->nullable();
        });
        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            foreach (QualityProductionSpecification::ITEM_FIELDS as $field) {
                $table->string($field)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('internal_rejects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('id_barang')->nullable();
            $this->addSnapshotColumns($table);
            $table->date('lot_production')->nullable();
            $table->date('finding_date');
            $table->string('defect_type');
            $table->double('defect_qty');
            $table->string('defect_photo')->nullable();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('outflow_defects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('id_barang')->nullable();
            $this->addSnapshotColumns($table);
            $table->date('lot_production')->nullable();
            $table->date('finding_date');
            $table->string('defect_type');
            $table->double('defect_qty');
            $table->string('defect_photo');
            $table->string('location')->nullable();
            $table->string('status')->nullable();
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

        $this->user = User::query()->create([
            'name' => 'Quality Operator',
            'email' => 'quality@example.test',
            'password' => 'password',
        ]);
        Auth::setUser($this->user);

        DB::table('employees')->insert([
            'id' => 1,
            'employee_name' => 'Quality Employee',
            'nik' => 'E-1',
            'departement' => 'Quality',
        ]);
        ItemMaster::query()->create([
            'id_barang' => 'ITEM-1',
            'customer' => 'Master Customer',
            'model' => 'Master Model',
            'fabric_code' => 'FC-1',
            'fabric' => 'Master Fabric',
            'color' => 'Blue',
            'ft' => 'FT-1',
            'foam' => 'Foam-1',
            'backing' => 'Backing-1',
            'wip_code' => 'WIP-1',
        ]);
    }

    protected function tearDown(): void
    {
        Auth::forgetGuards();
        Schema::dropIfExists('defect_photos');
        Schema::dropIfExists('outflow_defects');
        Schema::dropIfExists('internal_rejects');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_regular_create_uses_item_master_snapshot_for_both_quality_flows(): void
    {
        $this->storeInternal(array_merge($this->internalPayload(), [
            'id_barang' => 'ITEM-1',
            'item_customer' => 'Client-supplied value',
            'notes' => 'Internal note',
        ]));
        $this->storeExternal(array_merge($this->externalPayload(), [
            'id_barang' => 'ITEM-1',
            'item_customer' => 'Client-supplied value',
            'notes' => 'External note',
        ]));

        $this->assertDatabaseHas('internal_rejects', [
            'id' => 1,
            'production_type' => 'regular',
            'id_barang' => 'ITEM-1',
            'item_customer' => 'Master Customer',
            'item_model' => 'Master Model',
            'item_fabric_code' => 'FC-1',
            'item_color' => 'Blue',
            'notes' => 'Internal note',
        ]);
        $this->assertDatabaseHas('outflow_defects', [
            'id' => 1,
            'production_type' => 'regular',
            'id_barang' => 'ITEM-1',
            'item_customer' => 'Master Customer',
            'item_model' => 'Master Model',
            'item_fabric_code' => 'FC-1',
            'item_color' => 'Blue',
            'notes' => 'External note',
        ]);
    }

    public function test_trial_create_ignores_client_item_id_and_trims_optional_specifications(): void
    {
        $this->storeInternal(array_merge($this->internalPayload(), [
            'production_type' => 'trial',
            'id_barang' => 'ITEM-1',
            'item_customer' => '  Trial Customer  ',
            'item_model' => ' ',
        ]));
        $this->storeExternal(array_merge($this->externalPayload(), [
            'production_type' => 'trial',
            'id_barang' => 'ITEM-1',
            'item_fabric' => '  Trial Fabric  ',
            'item_color' => '',
        ]));

        $this->assertDatabaseHas('internal_rejects', [
            'id' => 1,
            'production_type' => 'trial',
            'id_barang' => null,
            'item_customer' => 'Trial Customer',
            'item_model' => null,
        ]);
        $this->assertDatabaseHas('outflow_defects', [
            'id' => 1,
            'production_type' => 'trial',
            'id_barang' => null,
            'item_fabric' => 'Trial Fabric',
            'item_color' => null,
        ]);
    }

    public function test_regular_without_item_and_invalid_production_types_are_rejected(): void
    {
        $this->assertValidationFailure(
            fn () => $this->storeInternal($this->internalPayload()),
            'id_barang',
        );
        $this->assertValidationFailure(
            fn () => $this->storeExternal($this->externalPayload()),
            'id_barang',
        );
        $this->assertValidationFailure(
            fn () => $this->storeInternal(array_merge($this->internalPayload(), ['production_type' => 'sample'])),
            'production_type',
        );
        $this->assertValidationFailure(
            fn () => $this->storeExternal(array_merge($this->externalPayload(), ['production_type' => 'sample'])),
            'production_type',
        );
    }

    public function test_edits_switch_to_trial_and_back_to_regular_for_both_flows(): void
    {
        $this->storeInternal(array_merge($this->internalPayload(), ['id_barang' => 'ITEM-1']));
        $this->storeExternal(array_merge($this->externalPayload(), ['id_barang' => 'ITEM-1']));

        $this->updateInternal(1, array_merge($this->internalPayload(), [
            'production_type' => 'trial',
            'item_customer' => '  Trial Customer ',
            'item_model' => 'Trial Model',
            'notes' => 'Updated internal note',
        ]));
        $this->updateExternal(1, array_merge($this->externalPayload(), [
            'production_type' => 'trial',
            'item_customer' => '  External Trial ',
            'notes' => 'Updated external note',
        ]));
        $this->assertDatabaseHas('internal_rejects', [
            'id' => 1,
            'id_barang' => null,
            'item_customer' => 'Trial Customer',
            'item_model' => 'Trial Model',
        ]);
        $this->assertDatabaseHas('outflow_defects', [
            'id' => 1,
            'id_barang' => null,
            'item_customer' => 'External Trial',
            'item_model' => null,
            'notes' => 'Updated external note',
        ]);
        $this->assertDatabaseHas('internal_rejects', [
            'id' => 1,
            'notes' => 'Updated internal note',
        ]);

        $this->updateInternal(1, array_merge($this->internalPayload(), [
            'production_type' => 'regular',
            'id_barang' => 'ITEM-1',
            'item_customer' => 'Ignored value',
        ]));
        $this->updateExternal(1, array_merge($this->externalPayload(), [
            'production_type' => 'regular',
            'id_barang' => 'ITEM-1',
            'item_customer' => 'Ignored value',
        ]));
        $this->assertDatabaseHas('internal_rejects', [
            'id' => 1,
            'production_type' => 'regular',
            'id_barang' => 'ITEM-1',
            'item_customer' => 'Master Customer',
        ]);
        $this->assertDatabaseHas('outflow_defects', [
            'id' => 1,
            'production_type' => 'regular',
            'id_barang' => 'ITEM-1',
            'item_customer' => 'Master Customer',
        ]);
    }

    public function test_trial_export_dashboard_photos_and_pareto_keep_empty_specifications(): void
    {
        $this->storeInternal(array_merge($this->internalPayload(), [
            'production_type' => 'trial',
            'item_customer' => '',
        ]));
        $this->storeExternal(array_merge($this->externalPayload(), [
            'production_type' => 'trial',
        ]));
        DB::table('defect_photos')->insert([
            [
                'internal_reject_id' => 1,
                'outflow_defect_id' => null,
                'path' => 'internal.jpg',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'internal_reject_id' => null,
                'outflow_defect_id' => 1,
                'path' => 'external.jpg',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $internalExport = new QualityInternalExport(
            '2026-10-20',
            '2026-10-20',
            $this->user->name,
            CarbonImmutable::now(),
            true,
            [],
            '',
            app(InternalRejectColumnFilter::class),
        );
        $externalExport = new QualityExternalExport(
            '2026-10-20',
            '2026-10-20',
            $this->user->name,
            CarbonImmutable::now(),
            true,
        );
        $internalPreview = $internalExport->preview();
        $externalPreview = $externalExport->preview();

        $this->assertContains('Production Type', $internalPreview['headings']);
        $this->assertContains('Production Type', $externalPreview['headings']);
        $this->assertContains('-', $internalPreview['rows'][0]);
        $this->assertContains('-', $externalPreview['rows'][0]);

        $request = Request::create('/dashboard/photos', 'GET', [
            'quality_start' => '2026-10-20',
            'quality_end' => '2026-10-20',
        ]);
        $photos = app(DashboardController::class)->photos($request)->getData(true);

        $this->assertSame(2, $photos['total']);
        $this->assertCount(2, $photos['items']);
        foreach ($photos['items'] as $item) {
            $this->assertSame('trial', $item['production_type']);
            $this->assertSame('-', $item['item']['customer']);
            $this->assertSame('-', $item['item']['model']);
            $this->assertSame('-', $item['item']['fabric']);
        }
    }

    public function test_quality_pages_do_not_render_modal_alpine_expressions_as_visible_text(): void
    {
        $internalHtml = view('internal-reject.internal-reject-create', [
            'errors' => new ViewErrorBag(),
            'internalRejectLookups' => [
                'employees' => [],
                'itemMasters' => [],
            ],
        ])->render();
        $externalHtml = view('outflow-defect.outflow-defect-create', [
            'errors' => new ViewErrorBag(),
            'itemMasters' => ItemMaster::query()->get(),
        ])->render();
        $internalEditHtml = view('internal-reject.internal-reject-edit', [
            'errors' => new ViewErrorBag(),
        ])->render();
        $externalEditHtml = view('outflow-defect.outflow-defect-edit', [
            'errors' => new ViewErrorBag(),
            'itemMasters' => ItemMaster::query()->get(),
        ])->render();

        $this->assertStringNotContainsString('querySelectorAll', strip_tags($internalHtml));
        $this->assertStringNotContainsString('querySelectorAll', strip_tags($externalHtml));
        $this->assertStringNotContainsString('querySelectorAll', strip_tags($internalEditHtml));
        $this->assertStringNotContainsString('querySelectorAll', strip_tags($externalEditHtml));
    }

    private function addSnapshotColumns(Blueprint $table): void
    {
        $table->string('production_type', 10)->default('regular');
        foreach (QualityProductionSpecification::ITEM_FIELDS as $field) {
            $table->string('item_'.$field)->nullable();
        }
    }

    private function storeInternal(array $payload): void
    {
        $request = Request::create('/internal-reject', 'POST', $payload);
        $request->setUserResolver(fn (): User => $this->user);

        app(InternalRejectController::class)->store(
            $request,
            app(ImageUploadService::class),
            app(QualityProductionSpecification::class),
        );
    }

    private function storeExternal(array $payload): void
    {
        $request = Request::create('/outflow-defect', 'POST', $payload);
        $request->setUserResolver(fn (): User => $this->user);

        app(OutflowDefectController::class)->store(
            $request,
            app(ImageUploadService::class),
            app(QualityProductionSpecification::class),
        );
    }

    private function updateInternal(int $id, array $payload): void
    {
        $request = Request::create('/internal-reject/'.$id, 'PUT', $payload);
        $request->setUserResolver(fn (): User => $this->user);

        app(InternalRejectController::class)->update(
            $request,
            \App\Models\InternalReject::query()->findOrFail($id),
            app(ImageUploadService::class),
            app(QualityProductionSpecification::class),
        );
    }

    private function updateExternal(int $id, array $payload): void
    {
        $request = Request::create('/outflow-defect/'.$id, 'PUT', $payload);
        $request->setUserResolver(fn (): User => $this->user);

        app(OutflowDefectController::class)->update(
            $request,
            \App\Models\OutflowDefect::query()->findOrFail($id),
            app(ImageUploadService::class),
            app(QualityProductionSpecification::class),
        );
    }

    private function internalPayload(): array
    {
        return [
            'production_type' => 'regular',
            'employee_id' => 1,
            'lot_production' => '2026-10-20',
            'finding_date' => '2026-10-20',
            'defect_type' => 'curl',
            'defect_qty' => '1',
        ];
    }

    private function externalPayload(): array
    {
        return [
            'production_type' => 'regular',
            'lot_production' => '2026-10-20',
            'finding_date' => '2026-10-20',
            'defect_type' => 'curl',
            'defect_qty' => '1',
            'status' => 'claim',
        ];
    }

    private function assertValidationFailure(callable $action, string $field): void
    {
        try {
            $action();
            $this->fail("Expected validation to fail for {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
