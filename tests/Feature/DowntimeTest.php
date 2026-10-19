<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DowntimeTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('remember_token', 100)->nullable();
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->unique(['name', 'guard_name']);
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
            $table->unique(['name', 'guard_name']);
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
        Schema::create('downtimes', function (Blueprint $table): void {
            $table->id();
            $table->string('report_no')->unique();
            $table->date('tanggal')->index();
            $table->string('machine');
            $table->string('faktor_4m1e')->nullable();
            $table->text('problem');
            $table->time('start_time');
            $table->time('end_time')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('status')->default('PENDING');
            $table->text('action_taken')->nullable();
            $table->decimal('loss_meter', 12, 2)->nullable();
            $table->foreignId('reported_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tanggal', 'machine']);
            $table->index('status');
        });
        URL::forceRootUrl('http://localhost');
        $this->withoutMiddleware();
        Carbon::setTestNow(Carbon::parse('2026-10-16 10:00:00', 'Asia/Jakarta'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->user = User::factory()->create();
        foreach (['downtime.view', 'downtime.create', 'downtime.edit', 'downtime.delete'] as $permissionName) {
            $permission = Permission::findOrCreate($permissionName, 'web');
            $this->user->givePermissionTo($permission);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Schema::dropIfExists('downtimes');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_store_calculates_midnight_duration_and_generates_daily_report_numbers(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload([
                'start_time' => '23:30',
                'end_time' => '00:15',
                'status' => 'RESOLVED',
                'loss_meter' => '25',
            ]));
        $response->assertCreated()
            ->assertJsonPath('downtime.report_no', 'DT-261015001')
            ->assertJsonPath('downtime.duration_minutes', 45)
            ->assertJsonPath('downtime.reported_by', $this->user->id);

        $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('downtime.report_no', 'DT-261015002')
            ->assertJsonPath('downtime.duration_minutes', null);
    }

    public function test_validation_rejects_zero_duration_and_status_mismatch(): void
    {
        $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload([
                'start_time' => '09:00',
                'end_time' => '09:00',
                'status' => 'RESOLVED',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_time');

        $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload([
                'end_time' => '11:00',
                'status' => 'PENDING',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_time');

    }

    public function test_update_keeps_report_number_and_reporter_while_recalculating_duration(): void
    {
        $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload())
            ->assertCreated();

        $downtimeId = DB::table('downtimes')->value('id');
        $originalReportNo = DB::table('downtimes')->value('report_no');

        $this->actingAs($this->user)
            ->putJson('/downtime/'.$downtimeId, $this->validPayload([
                'tanggal' => '2026-10-16',
                'start_time' => '08:00',
                'end_time' => '09:15',
                'status' => 'RESOLVED',
            ]))
            ->assertOk();

        $this->assertDatabaseHas('downtimes', [
            'id' => $downtimeId,
            'report_no' => $originalReportNo,
            'reported_by' => $this->user->id,
            'duration_minutes' => 75,
        ]);
        $this->assertSame(
            '2026-10-16',
            Carbon::parse((string) DB::table('downtimes')->where('id', $downtimeId)->value('tanggal'))->toDateString()
        );
    }

    public function test_data_endpoint_returns_server_side_rows_filtered_by_date(): void
    {
        $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload([
                'end_time' => '10:00',
                'status' => 'RESOLVED',
                'loss_meter' => '10',
                'faktor_4m1e' => 'Machine',
            ]))
            ->assertCreated();

        $this->actingAs($this->user)
            ->getJson('/downtime/data?draw=1&start=0&length=10&start_date=2026-10-01&end_date=2026-10-31')
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.machine', 'join foam')
            ->assertJsonMissingPath('charts');
    }

    public function test_show_endpoint_returns_date_in_native_date_input_format(): void
    {
        $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload([
                'tanggal' => '2026-10-15',
            ]))
            ->assertCreated();

        $downtimeId = DB::table('downtimes')->value('id');

        $this->actingAs($this->user)
            ->getJson('/downtime/'.$downtimeId)
            ->assertOk()
            ->assertJsonPath('tanggal', '2026-10-15');
    }

    public function test_destroy_soft_deletes_the_downtime(): void
    {
        $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload())
            ->assertCreated();

        $downtimeId = DB::table('downtimes')->value('id');
        $this->actingAs($this->user)
            ->deleteJson('/downtime/'.$downtimeId)
            ->assertOk();

        $this->assertSoftDeleted('downtimes', ['id' => $downtimeId]);
    }

    public function test_browser_crud_redirects_with_success_flash_messages(): void
    {
        $created = $this->actingAs($this->user)
            ->post('/downtime', $this->validPayload());

        $created->assertRedirect(route('downtime'))
            ->assertSessionHas('success', 'Downtime berhasil disimpan.');

        $downtimeId = DB::table('downtimes')->value('id');
        $updated = $this->actingAs($this->user)
            ->put('/downtime/'.$downtimeId, $this->validPayload([
                'problem' => 'Updated machine issue',
            ]));

        $updated->assertRedirect(route('downtime'))
            ->assertSessionHas('success', 'Downtime berhasil diperbarui.');

        $deleted = $this->actingAs($this->user)
            ->delete('/downtime/'.$downtimeId);

        $deleted->assertRedirect(route('downtime'))
            ->assertSessionHas('success', 'Downtime berhasil dihapus.');
        $this->assertSoftDeleted('downtimes', ['id' => $downtimeId]);
    }

    public function test_index_uses_date_filter_layout_and_separate_create_edit_modals_only(): void
    {
        $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload([
                'report_no' => 'ignored-by-server',
            ]))
            ->assertCreated();
        $this->actingAs($this->user)
            ->postJson('/downtime', $this->validPayload([
                'tanggal' => '2026-09-30',
                'problem' => 'Gangguan di luar rentang',
            ]))
            ->assertCreated();

        $this->withViewErrors([])
            ->actingAs($this->user)
            ->get('/downtime?start_date=2026-10-01&end_date=2026-10-31')
            ->assertOk()
            ->assertSee('Dari Tanggal')
            ->assertSee('Sampai Tanggal')
            ->assertSee('downtime-table')
            ->assertSee('downtime-create-modal')
            ->assertSee('downtime-edit-modal')
            ->assertSee('id="edit-tanggal" name="tanggal" type="date"', false)
            ->assertDontSee('edit-tanggal-display', false)
            ->assertSee('data-tanggal="2026-10-15"', false)
            ->assertSee('record.tanggal || fallbackDate', false)
            ->assertSee("input._flatpickr.setDate(validDate ? date : null, false)", false)
            ->assertSee('document.body.append(modal)', false)
            ->assertSee('style="z-index: 999999;"', false)
            ->assertDontSee('downtime-detail-modal')
            ->assertDontSee('downtime-factor-chart')
            ->assertDontSee('downtime-top-machines')
            ->assertDontSee('downtime-filter-status')
            ->assertSee('DT-261015001')
            ->assertSee('Motor berhenti mendadak')
            ->assertDontSee('Gangguan di luar rentang')
            ->assertSee('data-order="2026-10-15"', false)
            ->assertSee('data-row-action="edit"', false)
            ->assertSee('data-table-scroll-wrapper', false)
            ->assertSee('whitespace-nowrap', false)
            ->assertSee('sticky right-0 z-10 bg-white', false)
            ->assertSee('border-b border-gray-100 dark:border-gray-800', false)
            ->assertSee('text-theme-xs font-medium text-gray-500 dark:text-gray-400', false)
            ->assertSee('data-datatable-scroll', false)
            ->assertSee('datatable:configuring')
            ->assertDontSee('resources/js/downtime.js')
            ->assertSee('max-width: min(100%, 48rem);', false)
            ->assertSee('grid grid-cols-1 gap-5 sm:grid-cols-2', false)
            ->assertDontSee('height: min(75vh, 42rem);')
            ->assertSee('rounded-2xl border border-gray-200 bg-white shadow-xl', false);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_replace([
            'tanggal' => '2026-10-15',
            'machine' => 'join foam',
            'faktor_4m1e' => '',
            'problem' => 'Motor berhenti mendadak',
            'start_time' => '09:00',
            'end_time' => '',
            'status' => 'PENDING',
            'action_taken' => '',
            'loss_meter' => '',
        ], $overrides);
    }
}
