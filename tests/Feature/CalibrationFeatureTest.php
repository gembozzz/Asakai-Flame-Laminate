<?php

namespace Tests\Feature;

use App\Exports\CalibrationRowsExport;
use App\Models\CalibrationInstrument;
use App\Models\CalibrationPlan;
use App\Models\CalibrationRecord;
use App\Models\User;
use App\Reports\CalibrationMasterReport;
use App\Services\CalibrationImportService;
use App\Services\CalibrationScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class CalibrationFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_calibration_routes_require_the_configured_permission(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('calibration-master'))
            ->assertForbidden();
        $this->getJson(route('calibration.reminders'))->assertForbidden();
        $this->get(route('calibration-master-schedule'))->assertForbidden();

        $this->postJson(route('calibration-master.import'))
            ->assertForbidden();

        $this->actingAs($this->userWithPermissions(['calibration-master.create']))
            ->postJson(route('calibration-master.import'))
            ->assertForbidden();
    }

    public function test_internal_plan_enters_late_status_after_fourteen_full_days(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'TB-GRACE',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 1,
            'plan_day' => 12,
            'plan_start_year' => 2027,
        ]);
        CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2027,
            'plan_month' => 1,
            'plan_day' => 12,
        ]);
        $shortMonthPlan = new CalibrationPlan([
            'plan_year' => 2027,
            'plan_month' => 2,
            'plan_day' => 31,
        ]);
        $this->assertSame(
            '2027-02-28',
            app(CalibrationScheduleService::class)->internalPlanDate($shortMonthPlan)->toDateString(),
        );
        $this->assertSame(
            '2027-02-14',
            app(CalibrationScheduleService::class)
                ->graceDeadline(CarbonImmutable::parse('2027-01-31'), 'internal')
                ->toDateString(),
        );

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-26'));
            $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
                ->getJson(route('calibration-internal.data', ['year' => 2027]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.0.plan_status', 'plan')
                ->assertJsonPath('summary.late_count', 0);

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-27'));
            $this->getJson(route('calibration-internal.data', ['year' => 2027, 'filter' => 'late']))
                ->assertOk()
                ->assertJsonPath('rows.0.months.0.plan_status', 'late')
                ->assertJsonPath('summary.late_count', 1)
                ->assertJsonPath('pagination.total', 1);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_external_plan_enters_late_status_after_one_calendar_month(): void
    {
        $this->assertSame(
            '2027-02-28',
            app(CalibrationScheduleService::class)
                ->graceDeadline(CarbonImmutable::parse('2027-01-31'), 'external')
                ->toDateString(),
        );

        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'LM-GRACE',
            'name' => 'Lux Meter',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'external',
            'interval_months' => 12,
            'last_calibrated_at' => '2026-06-20',
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-07-20'));
            $this->actingAs($this->userWithPermissions(['calibration-external.view']))
                ->getJson(route('calibration-external.data', ['year' => 2027]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.5.plan_status', 'plan')
                ->assertJsonPath('rows.0.status', 'Segera')
                ->assertJsonPath('summary.late', 0);

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-07-21'));
            $this->getJson(route('calibration-external.data', ['year' => 2027]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.5.plan_status', 'late')
                ->assertJsonPath('rows.0.status', 'Terlambat')
                ->assertJsonPath('summary.late', 1);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_master_schedule_uses_the_one_month_grace_period(): void
    {
        CalibrationInstrument::create([
            'inst_no_new' => 'MS-GRACE',
            'name' => 'Master Gauge',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'master',
            'interval_months' => 12,
            'last_calibrated_at' => '2026-06-20',
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-07-20'));
            $this->actingAs($this->userWithPermissions(['calibration-master-schedule.view']))
                ->getJson(route('calibration-master-schedule.data', ['year' => 2027]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.5.plan_status', 'plan')
                ->assertJsonPath('rows.0.status', 'Segera')
                ->assertJsonPath('summary.late', 0);

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-07-21'));
            $this->getJson(route('calibration-master-schedule.data', ['year' => 2027]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.5.plan_status', 'late')
                ->assertJsonPath('rows.0.status', 'Terlambat')
                ->assertJsonPath('summary.late', 1);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_calibration_reminders_start_at_sixty_days_and_only_include_visible_schedules(): void
    {
        $internal = CalibrationInstrument::create([
            'inst_no_new' => 'TB-REMINDER',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 1,
            'plan_day' => 12,
            'plan_start_year' => 2027,
        ]);
        $internalPlan = CalibrationPlan::create([
            'instrument_id' => $internal->id,
            'plan_year' => 2027,
            'plan_month' => 1,
            'plan_day' => 12,
        ]);
        $external = CalibrationInstrument::create([
            'inst_no_new' => 'LM-REMINDER',
            'name' => 'Lux Meter',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'external',
            'interval_months' => 12,
            'last_calibrated_at' => '2026-01-12',
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-12'));
            $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
                ->getJson(route('calibration.reminders'))
                ->assertOk()
                ->assertJsonCount(0, 'items');

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-13'));
            $this->getJson(route('calibration.reminders'))
                ->assertOk()
                ->assertJsonPath('total', 1)
                ->assertJsonPath('items.0.type', 'internal')
                ->assertJsonPath('items.0.plan_date', '2027-01-12');

            $this->actingAs($this->userWithPermissions([
                'calibration-internal.view',
                'calibration-external.view',
            ]))
                ->getJson(route('calibration.reminders'))
                ->assertOk()
                ->assertJsonPath('total', 2);

            $internal->records()->create([
                'plan_id' => $internalPlan->id,
                'calibrated_at' => '2027-01-12',
                'result' => 'pass',
            ]);
            $external->records()->create(['calibrated_at' => '2027-01-12']);

            $this->getJson(route('calibration.reminders'))
                ->assertOk()
                ->assertJsonPath('total', 0)
                ->assertJsonCount(0, 'items');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_instrument_with_calibration_history_can_be_archived_without_deleting_history(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
        ]);
        $plan = CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2026,
            'plan_month' => 2,
        ]);
        $record = CalibrationRecord::create([
            'instrument_id' => $instrument->id,
            'plan_id' => $plan->id,
            'calibrated_at' => '2026-02-15',
            'result' => 'pass',
        ]);

        $this->actingAs($this->userWithPermissions(['calibration-master.delete']))
            ->deleteJson(route('calibration-master.destroy', $instrument))
            ->assertOk()
            ->assertJsonPath('message', 'Alat berhasil diarsipkan. Riwayat kalibrasi tetap disimpan.');

        $this->assertSoftDeleted('calibration_instruments', ['id' => $instrument->id]);
        $this->assertDatabaseHas('calibration_plans', ['id' => $plan->id, 'instrument_id' => $instrument->id]);
        $this->assertDatabaseHas('calibration_records', ['id' => $record->id, 'instrument_id' => $instrument->id]);
    }

    public function test_calibration_pages_render_with_view_permissions(): void
    {
        $this->actingAs($this->userWithPermissions([
            'calibration-master.view',
            'calibration-internal.view',
            'calibration-external.view',
            'calibration-master-schedule.view',
        ]));

        $this->get(route('calibration-master'))
            ->assertOk()
            ->assertSee('Daftar Alat Kalibrasi')
            ->assertSee('TIMBANGAN DIGITAL')
            ->assertSee('filteredSuggestions')
            ->assertDontSee('planStartYears()', false)
            ->assertDontSee('Setting Schedule Plan')
            ->assertDontSee('Tanggal plan')
            ->assertSee('Tampilkan pilihan nama alat')
            ->assertDontSee('Inst No. Baru')
            ->assertDontSee('Kode Baru (Inst No. new)')
            ->assertSee('suggestions.location')
            ->assertSee('Karawang 1')
            ->assertSee('Karawang 2')
            ->assertSee('Tangerang')
            ->assertSee('Cikupa');
        $this->get(route('calibration-internal'))
            ->assertOk()
            ->assertSee('Schedule Kalibrasi Internal')
            ->assertSee('Merk · Kapasitas')
            ->assertSee('kal-month-header-cell')
            ->assertSee('kal-month-subheaders')
            ->assertSee('Pilih tahun schedule')
            ->assertSee('selectableYears()', false)
            ->assertDontSee('month.plans')
            ->assertSee('Dept')
            ->assertSee('Plant')
            ->assertSee('aria-label="Filter Dept"', false)
            ->assertSee('aria-label="Filter Plant"', false)
            ->assertDontSee('Lokasi');
        $this->get(route('calibration-external'))
            ->assertOk()
            ->assertSee('Schedule Kalibrasi External')
            ->assertSee('kal-external-matrix-grid')
            ->assertSee('kal-month-header-cell')
            ->assertSee('kal-month-subheaders')
            ->assertSee('Pilih tahun schedule')
            ->assertSee('selectableYears()', false)
            ->assertDontSee('month.plans')
            ->assertSee('Dept')
            ->assertSee('Plant')
            ->assertSee('aria-label="Filter Dept"', false)
            ->assertSee('aria-label="Filter Plant"', false)
            ->assertDontSee('Lokasi')
            ->assertSee('Plan')
            ->assertSee('Action');
        $this->get(route('calibration-master-schedule'))
            ->assertOk()
            ->assertSee('Schedule Kalibrasi Master Alat')
            ->assertSee('Total Master Alat');
    }

    public function test_schedule_setup_actions_are_available_on_each_schedule_page(): void
    {
        $this->actingAs($this->userWithPermissions([
            'calibration-internal.view',
            'calibration-internal.setup',
            'calibration-external.view',
            'calibration-external.setup',
            'calibration-master-schedule.view',
            'calibration-master-schedule.setup',
        ]));

        foreach (['calibration-internal', 'calibration-external', 'calibration-master-schedule'] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertSee('Atur Schedule')
                ->assertSee('Instrument No.')
                ->assertSee('Departemen')
                ->assertSee('Plant / Lokasi')
                ->assertSee('Tipe Kalibrasi')
                ->assertSee('kal-schedule-settings-panel')
                ->assertSee('kal-schedule-settings-content')
                ->assertSee('kal-modal-form')
                ->assertSee('scheduleInstrument?.location')
                ->assertSee('readonly');
        }
    }

    public function test_existing_master_edit_permission_can_configure_internal_schedule(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'TB-LEGACY-EDIT',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
        ]);
        $this->actingAs($this->userWithPermissions([
            'calibration-master.edit',
            'calibration-internal.view',
        ]))
            ->get(route('calibration-internal'))
            ->assertOk()
            ->assertSee('Atur Schedule');

        $this->putJson(route('calibration-internal.setup', $instrument), [
            'first_plan_month' => 2,
            'plan_day' => 25,
            'plan_start_year' => 2027,
        ])->assertOk();

        $this->assertSame(4, $instrument->plans()->count());
    }

    public function test_master_schedule_is_separate_and_uses_external_interval_behavior(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));
        $master = CalibrationInstrument::create([
            'inst_no_new' => 'MS-01',
            'name' => 'Master Gauge',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'master',
            'interval_months' => 12,
            'last_calibrated_at' => '2026-02-05',
        ]);
        $external = CalibrationInstrument::create([
            'inst_no_new' => 'EX-01',
            'name' => 'External Gauge',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'external',
            'interval_months' => 12,
            'last_calibrated_at' => '2026-02-05',
        ]);

        try {
            $this->actingAs($this->userWithPermissions([
                'calibration-master-schedule.view',
                'calibration-master-schedule.record',
                'calibration.export',
            ]))
                ->getJson(route('calibration-master-schedule.data', ['year' => 2027]))
                ->assertOk()
                ->assertJsonPath('pagination.total', 1)
                ->assertJsonPath('rows.0.inst_no_new', 'MS-01')
                ->assertJsonPath('rows.0.months.1.plan_date', '2027-02-05')
                ->assertJsonPath('months.1.plans', 1);

            $this->postJson(route('calibration-master-schedule.record.store', $external), [
                'calibrated_at' => '2027-02-10',
            ])->assertNotFound();

            $this->postJson(route('calibration-master-schedule.record.store', $master), [
                'calibrated_at' => '2027-02-10',
                'vendor' => 'Lab Kalibrasi',
                'certificate_no' => 'MS-CERT-01',
            ])
                ->assertCreated();

            $this->assertDatabaseHas('calibration_records', [
                'instrument_id' => $master->id,
                'calibrated_at' => '2027-02-10 00:00:00',
                'certificate_no' => 'MS-CERT-01',
            ]);
            $this->assertSame('2027-02-10', $master->refresh()->last_calibrated_at->toDateString());

            $this->getJson(route('calibration-master-schedule.data', ['year' => 2028]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.1.plan_date', '2028-02-10')
                ->assertJsonPath('months.1.plans', 1);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_master_type_without_a_last_calibration_date_has_no_plan_until_entered(): void
    {
        $this->actingAs($this->userWithPermissions([
            'calibration-master.view',
            'calibration-master.create',
            'calibration-master-schedule.view',
        ]))
            ->postJson(route('calibration-master.store'), [
                'inst_no' => 'MS-NODATE',
                'name' => 'Master Instrument',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'master',
                'first_plan_month' => 1,
                'interval_months' => 24,
            ])
            ->assertCreated()
            ->assertJsonPath('instrument.calibration_type', 'master');

        $instrument = CalibrationInstrument::where('inst_no_new', 'MS-NODATE')->firstOrFail();
        $this->assertSame(0, $instrument->records()->count());

        $this->getJson(route('calibration-master.data', ['type' => 'master']))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.type', '<span class="kal-badge kal-badge-external">Master Alat</span>');

        $this->getJson(route('calibration-master-schedule.data', ['year' => 2027]))
            ->assertOk()
            ->assertJsonPath('rows.0.id', $instrument->id)
            ->assertJsonPath('rows.0.next_date', null)
            ->assertJsonPath('rows.0.status', 'Data kosong')
            ->assertJsonPath('months.0.plans', 0);
    }

    public function test_adding_an_internal_instrument_defers_plan_creation_to_schedule_setup(): void
    {
        $this->actingAs($this->userWithPermissions(['calibration-master.create']))
            ->postJson(route('calibration-master.store'), [
                'inst_no' => 'TB-SETUP',
                'name' => 'Timbangan Digital',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'internal',
                'first_plan_month' => 3,
                'plan_start_year' => 2027,
            ])
            ->assertCreated();

        $instrument = CalibrationInstrument::where('inst_no', 'TB-SETUP')->firstOrFail();
        $this->assertNull($instrument->first_plan_month);
        $this->assertSame(0, $instrument->plans()->count());
        $this->assertNull($instrument->interval_months);

        $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
            ->putJson(route('calibration-internal.setup', $instrument), [
                'first_plan_month' => 8,
                'plan_day' => 31,
                'plan_start_year' => 2027,
            ])
            ->assertForbidden();

        $this->actingAs($this->userWithPermissions(['calibration-internal.setup']))
            ->putJson(route('calibration-internal.setup', $instrument), [
                'first_plan_month' => 8,
                'plan_day' => 31,
                'plan_start_year' => 2027,
            ])
            ->assertOk();

        $this->assertDatabaseHas('calibration_instruments', [
            'id' => $instrument->id,
            'first_plan_month' => 2,
            'plan_day' => 31,
            'plan_start_year' => 2027,
        ]);
        $this->assertSame(
            [[2027, 2], [2027, 8], [2028, 2], [2028, 8]],
            $instrument->plans()->orderBy('plan_year')->orderBy('plan_month')->get(['plan_year', 'plan_month'])
                ->map(fn (CalibrationPlan $plan): array => [$plan->plan_year, $plan->plan_month])
                ->all(),
        );
    }

    public function test_external_and_master_schedule_setup_create_an_initial_actual_date(): void
    {
        foreach ([
            ['external', 'calibration-external.setup', 'calibration-external.setup'],
            ['master', 'calibration-master-schedule.setup', 'calibration-master-schedule.setup'],
        ] as [$type, $permission, $route]) {
            $instrument = CalibrationInstrument::create([
                'inst_no_new' => 'SETUP-'.strtoupper($type),
                'name' => 'Alat '.$type,
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => $type,
            ]);

            $this->actingAs($this->userWithPermissions([$permission]))
                ->putJson(route($route, $instrument), [
                    'interval_months' => 24,
                    'last_calibrated_at' => '2026-06-20',
                ])
                ->assertOk();

            $this->assertDatabaseHas('calibration_instruments', [
                'id' => $instrument->id,
                'interval_months' => 24,
            ]);
            $this->assertSame('2026-06-20', $instrument->refresh()->last_calibrated_at->toDateString());
            $this->assertSame(
                '2026-06-20',
                $instrument->records()->firstOrFail()->calibrated_at->toDateString(),
            );
        }
    }

    public function test_master_schedule_reminders_use_their_own_permission_and_destination(): void
    {
        CalibrationInstrument::create([
            'inst_no_new' => 'MS-REMINDER',
            'name' => 'Master Gauge',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'master',
            'interval_months' => 12,
            'last_calibrated_at' => '2026-01-12',
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-13'));
            $this->actingAs($this->userWithPermissions(['calibration-master-schedule.view']))
                ->getJson(route('calibration.reminders'))
                ->assertOk()
                ->assertJsonPath('total', 1)
                ->assertJsonPath('items.0.type', 'master')
                ->assertJsonPath('items.0.type_label', 'Master Alat')
                ->assertJsonPath(
                    'items.0.url',
                    route('calibration-master-schedule', ['year' => 2027]),
                );

            $this->actingAs($this->userWithPermissions(['calibration-external.view']))
                ->getJson(route('calibration.reminders'))
                ->assertOk()
                ->assertJsonCount(0, 'items');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_schedule_rows_can_be_filtered_by_department_and_plant(): void
    {
        CalibrationInstrument::create([
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
        ]);
        CalibrationInstrument::create([
            'inst_no_new' => 'TB-02',
            'name' => 'Timbangan Presisi',
            'department' => 'QC TEXTILE',
            'location' => 'Tangerang',
            'calibration_type' => 'internal',
        ]);
        CalibrationInstrument::create([
            'inst_no_new' => 'LM-01',
            'name' => 'Lux Meter',
            'department' => 'QC AUTO',
            'location' => 'Tangerang',
            'calibration_type' => 'external',
        ]);

        $this->actingAs($this->userWithPermissions([
            'calibration-internal.view',
            'calibration-external.view',
        ]))
            ->getJson(route('calibration-internal.data', [
                'year' => 2027,
                'filters' => ['department' => ['QC AUTO']],
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.department', 'QC AUTO')
            ->assertJsonCount(2, 'filter_options.department');

        $this->getJson(route('calibration-external.data', [
            'year' => 2027,
            'filters' => ['location' => ['Tangerang']],
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.location', 'Tangerang')
            ->assertJsonPath('filter_options.location.0.value', 'Tangerang');
    }

    public function test_calibration_schedules_accept_past_and_future_years(): void
    {
        $this->actingAs($this->userWithPermissions([
            'calibration-internal.view',
            'calibration-external.view',
        ]));

        foreach (['calibration-internal.data', 'calibration-external.data'] as $routeName) {
            foreach ([2025, 2029] as $year) {
                $this->getJson(route($routeName, ['year' => $year]))
                    ->assertOk()
                    ->assertJsonPath('year', $year);
            }
        }
    }

    public function test_role_page_separates_calibration_permissions_by_section(): void
    {
        $this->actingAs($this->userWithPermissions([
            'role.view',
            'calibration-master.view',
            'calibration-internal.view',
            'calibration-internal.record',
            'calibration-external.view',
            'calibration-external.record',
            'calibration-master-schedule.view',
            'calibration-master-schedule.record',
            'calibration.export',
        ]))
            ->get(route('role.index'))
            ->assertOk()
            ->assertSee('Master Alat')
            ->assertSee('Kalibrasi Internal')
            ->assertSee('Kalibrasi External')
            ->assertSee('Schedule Master Alat')
            ->assertSee('Ekspor Kalibrasi')
            ->assertSee('View')
            ->assertSee('Record')
            ->assertSee('Export');
    }

    public function test_master_table_filters_rows_and_returns_column_options(): void
    {
        CalibrationInstrument::create([
            'inst_no' => 'TB-08',
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'brand' => 'Mettler',
            'capacity' => '200 gr',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 2,
            'plan_start_year' => 2027,
        ]);
        CalibrationInstrument::create([
            'inst_no' => 'LM-01',
            'inst_no_new' => 'LM-01',
            'name' => 'Lux Meter',
            'brand' => 'Krisbow',
            'capacity' => '60 lx',
            'department' => 'QC TEXTILE',
            'location' => 'Tangerang',
            'calibration_type' => 'external',
            'interval_months' => 24,
            'first_plan_month' => 10,
        ]);

        $response = $this->actingAs($this->userWithPermissions([
            'calibration-master.view',
            'calibration-master.edit',
            'calibration-master.delete',
            'calibration.export',
        ]))
            ->getJson(route('calibration-master.data', [
                'filters' => ['department' => ['QC AUTO']],
            ]));
        $response
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.inst_no', '<strong>TB-01</strong>')
            ->assertJsonMissingPath('data.0.inst_no_new');
        $this->assertStringContainsString('aria-label="Edit alat"', $response->json('data.0.actions'));
        $this->assertStringContainsString('<svg', $response->json('data.0.actions'));
        $this->assertStringContainsString('aria-label="Hapus alat"', $response->json('data.0.actions'));

        Excel::fake();
        $this->get(route('calibration.master.export', ['search' => 'TB-01']))->assertOk();
        Excel::assertDownloaded('master-alat-kalibrasi.xlsx', function (CalibrationRowsExport $export): bool {
            return $export->headings()[1] === 'Inst No.'
                && $export->array()[0][1] === 'TB-01'
                && $export->array()[0][2] === 'Timbangan Digital';
        });

        $this->getJson(route('calibration-master.filter-options', [
            'column' => 'type',
            'filters' => ['department' => ['QC AUTO']],
        ]))
            ->assertOk()
            ->assertJsonPath('values.0.value', 'Internal')
            ->assertJsonCount(1, 'values');
    }

    public function test_master_accepts_manual_department_with_a_configured_location(): void
    {
        $this->actingAs($this->userWithPermissions(['calibration-master.create']))
            ->postJson(route('calibration-master.store'), [
                'inst_no' => 'CUSTOM-01',
                'name' => 'Alat Custom',
                'brand' => 'Merk Custom',
                'capacity' => '10 unit',
                'department' => 'DEPARTEMEN BARU',
                'location' => 'Cikupa',
                'calibration_type' => 'internal',
                'first_plan_month' => 3,
                'plan_start_year' => 2027,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('calibration_instruments', [
            'inst_no' => 'CUSTOM-01',
            'inst_no_new' => 'CUSTOM-01',
            'department' => 'DEPARTEMEN BARU',
            'location' => 'Cikupa',
        ]);
    }

    public function test_master_rejects_locations_outside_the_four_configured_plants(): void
    {
        $this->actingAs($this->userWithPermissions(['calibration-master.create']))
            ->postJson(route('calibration-master.store'), [
                'inst_no' => 'CUSTOM-02',
                'name' => 'Alat Custom',
                'department' => 'DEPARTEMEN BARU',
                'location' => 'Plant Baru',
                'calibration_type' => 'internal',
                'first_plan_month' => 3,
                'plan_start_year' => 2027,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location');
    }

    public function test_master_edit_updates_instrument_fields_without_changing_schedule(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'TB-08',
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Lama',
            'brand' => 'AND',
            'capacity' => '300 gr',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 3,
            'plan_start_year' => 2026,
        ]);
        CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2027,
            'plan_month' => 3,
        ]);
        $completedHistoricalPlan = CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2026,
            'plan_month' => 3,
        ]);
        $instrument->records()->create([
            'plan_id' => $completedHistoricalPlan->id,
            'calibrated_at' => '2026-04-10',
            'result' => 'pass',
        ]);

        try {
            $this->actingAs($this->userWithPermissions(['calibration-master.edit']))
                ->post(route('calibration-master.update', $instrument), [
                    '_method' => 'PUT',
                    'inst_no' => 'TB-01-EDIT',
                    'name' => 'Timbangan Baru',
                    'brand' => 'Mettler',
                    'capacity' => '500 gr',
                    'department' => 'QC TEXTILE',
                    'location' => 'Tangerang',
                    'calibration_type' => 'internal',
                ], ['Accept' => 'application/json'])
                ->assertOk()
                ->assertJsonPath('instrument.inst_no', 'TB-01-EDIT')
                ->assertJsonPath('instrument.inst_no_new', 'TB-01-EDIT');

            $this->assertDatabaseHas('calibration_instruments', [
                'id' => $instrument->id,
                'inst_no' => 'TB-01-EDIT',
                'inst_no_new' => 'TB-01-EDIT',
                'name' => 'Timbangan Baru',
                'brand' => 'Mettler',
                'capacity' => '500 gr',
                'department' => 'QC TEXTILE',
                'location' => 'Tangerang',
                'first_plan_month' => 3,
                'plan_start_year' => 2026,
            ]);
            $this->assertDatabaseHas('calibration_plans', [
                'instrument_id' => $instrument->id,
                'plan_year' => 2027,
                'plan_month' => 3,
            ]);
            $this->assertDatabaseHas('calibration_plans', [
                'id' => $completedHistoricalPlan->id,
            ]);
            $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
                ->getJson(route('calibration-internal.data', ['year' => 2027]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.2.plan_status', 'plan')
                ->assertJsonPath('rows.0.months.3.plan_status', null);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_master_plan_label_uses_current_configuration_instead_of_preserved_past_plans(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'TB-10',
            'inst_no_new' => 'TB-10',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 1,
            'plan_start_year' => 2026,
        ]);
        foreach ([3, 9] as $month) {
            CalibrationPlan::create([
                'instrument_id' => $instrument->id,
                'plan_year' => 2026,
                'plan_month' => $month,
            ]);
        }

        $this->actingAs($this->userWithPermissions(['calibration-master.view']))
            ->getJson(route('calibration-master.data'))
            ->assertOk()
            ->assertJsonPath('data.0.plan', 'Jan · Jul');
    }

    public function test_saving_master_repairs_stale_schedule_even_when_plan_settings_are_unchanged(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'TB-11',
            'inst_no_new' => 'TB-11',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 1,
            'plan_start_year' => 2027,
        ]);
        foreach ([3, 9] as $month) {
            CalibrationPlan::create([
                'instrument_id' => $instrument->id,
                'plan_year' => 2027,
                'plan_month' => $month,
            ]);
        }

        $this->actingAs($this->userWithPermissions(['calibration-internal.setup']))
            ->putJson(route('calibration-internal.setup', $instrument), [
                'first_plan_month' => 1,
                'plan_start_year' => 2027,
                'plan_day' => 25,
            ])
            ->assertOk();

        $this->assertSame(
            [[2027, 1], [2027, 7], [2028, 1], [2028, 7]],
            $instrument->plans()->orderBy('plan_year')->orderBy('plan_month')->get(['plan_year', 'plan_month'])
                ->map(fn (CalibrationPlan $plan): array => [$plan->plan_year, $plan->plan_month])
                ->all(),
        );
    }

    public function test_changing_internal_plan_day_updates_open_plans_but_preserves_completed_plan_date(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'TB-PLAN-DAY',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 1,
            'plan_day' => 25,
            'plan_start_year' => 2027,
        ]);
        $completedPlan = CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2027,
            'plan_month' => 1,
            'plan_day' => 25,
        ]);
        CalibrationRecord::create([
            'instrument_id' => $instrument->id,
            'plan_id' => $completedPlan->id,
            'calibrated_at' => '2027-01-25',
            'result' => 'pass',
        ]);
        CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2027,
            'plan_month' => 7,
            'plan_day' => 25,
        ]);

        $this->actingAs($this->userWithPermissions(['calibration-internal.setup']))
            ->putJson(route('calibration-internal.setup', $instrument), [
                'first_plan_month' => 1,
                'plan_day' => 12,
                'plan_start_year' => 2027,
            ])
            ->assertOk();

        $this->assertDatabaseHas('calibration_plans', [
            'id' => $completedPlan->id,
            'plan_day' => 25,
        ]);
        $this->assertDatabaseHas('calibration_plans', [
            'instrument_id' => $instrument->id,
            'plan_year' => 2027,
            'plan_month' => 7,
            'plan_day' => 12,
        ]);
        $this->assertDatabaseHas('calibration_plans', [
            'instrument_id' => $instrument->id,
            'plan_year' => 2028,
            'plan_month' => 1,
            'plan_day' => 12,
        ]);
    }

    public function test_changing_internal_plan_moves_completed_plan_markers_without_moving_actual_dates(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04'));
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'TB-12',
            'inst_no_new' => 'TB-12',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 3,
            'plan_start_year' => 2026,
        ]);
        $marchPlan = CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2026,
            'plan_month' => 3,
        ]);
        $septemberPlan = CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2026,
            'plan_month' => 9,
        ]);
        $marchRecord = $instrument->records()->create([
            'plan_id' => $marchPlan->id,
            'calibrated_at' => '2026-04-10',
            'result' => 'pass',
        ]);
        $septemberRecord = $instrument->records()->create([
            'plan_id' => $septemberPlan->id,
            'calibrated_at' => '2026-10-15',
            'result' => 'pass',
        ]);

        try {
            $this->actingAs($this->userWithPermissions(['calibration-internal.setup']))
                ->putJson(route('calibration-internal.setup', $instrument), [
                    'first_plan_month' => 1,
                    'plan_start_year' => 2026,
                    'plan_day' => 25,
                ])
                ->assertOk();

            $this->assertSame(1, $marchRecord->refresh()->plan->plan_month);
            $this->assertSame(7, $septemberRecord->refresh()->plan->plan_month);
            $this->assertSame('2026-04-10', $marchRecord->calibrated_at->toDateString());
            $this->assertSame('2026-10-15', $septemberRecord->calibrated_at->toDateString());

            $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
                ->getJson(route('calibration-internal.data', ['year' => 2026]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.0.plan_status', 'plan')
                ->assertJsonPath('rows.0.months.2.plan_status', null)
                ->assertJsonPath('rows.0.months.3.actual.date', '10/04')
                ->assertJsonPath('rows.0.months.3.actual.plan_month', 1)
                ->assertJsonPath('rows.0.months.6.plan_status', 'plan')
                ->assertJsonPath('rows.0.months.8.plan_status', null)
                ->assertJsonPath('rows.0.months.9.actual.date', '15/10')
                ->assertJsonPath('rows.0.months.9.actual.plan_month', 7);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_internal_plan_generation_is_idempotent_and_uses_six_month_intervals(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'TB-08',
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 2,
            'plan_start_year' => 2027,
        ]);
        $service = app(CalibrationScheduleService::class);

        $service->createInitialPlans($instrument, 2027);
        $service->createInitialPlans($instrument, 2027);

        $this->assertSame([2, 8, 2, 8], $instrument->plans()->orderBy('plan_year')->orderBy('plan_month')->pluck('plan_month')->all());
        $this->assertSame([2027, 2027, 2028, 2028], $instrument->plans()->orderBy('plan_year')->orderBy('plan_month')->pluck('plan_year')->all());
    }

    public function test_internal_plan_regeneration_replaces_uncompleted_plans_and_preserves_actual_history(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));

        try {
            $instrument = CalibrationInstrument::create([
                'inst_no_new' => 'TB-09',
                'name' => 'Timbangan Digital',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'internal',
                'first_plan_month' => 2,
                'plan_start_year' => 2027,
            ]);
            $stalePlan = CalibrationPlan::create([
                'instrument_id' => $instrument->id,
                'plan_year' => 2027,
                'plan_month' => 3,
            ]);
            $completedPlan = CalibrationPlan::create([
                'instrument_id' => $instrument->id,
                'plan_year' => 2026,
                'plan_month' => 4,
            ]);
            $instrument->records()->create([
                'plan_id' => $completedPlan->id,
                'calibrated_at' => '2026-05-01',
                'result' => 'pass',
            ]);

            app(CalibrationScheduleService::class)->regeneratePlans($instrument);

            $this->assertSame(
                [[2026, 4], [2027, 2], [2027, 8], [2028, 2], [2028, 8]],
                $instrument->plans()->orderBy('plan_year')->orderBy('plan_month')->get(['plan_year', 'plan_month'])
                    ->map(fn (CalibrationPlan $plan): array => [$plan->plan_year, $plan->plan_month])
                    ->all(),
            );
            $this->assertDatabaseMissing('calibration_plans', ['id' => $stalePlan->id]);
            $this->assertDatabaseHas('calibration_plans', ['id' => $completedPlan->id]);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_internal_actual_can_be_saved_against_a_plan_with_a_private_certificate(): void
    {
        Storage::fake('local');
        $user = $this->userWithPermissions(['calibration-internal.record']);
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'TB-08',
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 2,
            'plan_start_year' => 2027,
        ]);
        $plan = CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2027,
            'plan_month' => 2,
        ]);

        $this->actingAs($user)->postJson(route('calibration-internal.record.store', $instrument), [
            'plan_id' => $plan->id,
            'calibrated_at' => '2027-02-20',
            'result' => 'pass',
            'performed_by' => 'Teknisi QC',
            'certificate' => UploadedFile::fake()->create('hasil.pdf', 12, 'application/pdf'),
        ])->assertOk();

        $record = CalibrationRecord::where('plan_id', $plan->id)->firstOrFail();
        $this->assertSame('hasil.pdf', $record->certificate_name);
        $this->assertTrue(Storage::disk('local')->exists($record->certificate_path));
    }

    public function test_internal_schedule_keeps_plan_month_when_actual_occurs_later(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
        ]);
        $plan = CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2027,
            'plan_month' => 1,
        ]);
        $record = $instrument->records()->create([
            'plan_id' => $plan->id,
            'calibrated_at' => '2027-03-15',
            'result' => 'pass',
            'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2027/calibration.pdf',
            'certificate_name' => 'calibration.pdf',
        ]);

        $this->actingAs($this->userWithPermissions([
            'calibration-internal.view',
            'calibration.export',
        ]))
            ->getJson(route('calibration-internal.data', ['year' => 2027]))
            ->assertOk()
            ->assertJsonPath('rows.0.months.0.plan_status', 'plan')
            ->assertJsonPath('rows.0.months.0.status', 'plan')
            ->assertJsonPath('rows.0.months.2.status', 'done')
            ->assertJsonPath('rows.0.months.2.actual.date', '15/03')
            ->assertJsonPath('rows.0.months.2.actual.plan_id', $plan->id)
            ->assertJsonPath('rows.0.certificate_preview_url', route('calibration.certificate.preview', $record))
            ->assertJsonPath('rows.0.certificate_preview_type', 'pdf')
            ->assertJsonPath('rows.0.certificate_name', 'calibration.pdf');

        $exportResponse = $this->get(route('calibration.internal.export', ['year' => 2027]))->assertOk();
        $export = $this->loadWorkbookFromDownload($exportResponse)->getSheetByName('INTERNAL');
        $this->assertSame('TB-01', $export->getCell('C13')->getValue());
        $this->assertSame('TIMBANGAN DIGITAL', $export->getCell('D13')->getValue());
        $this->assertSame('○', $export->getCell('K13')->getValue());
        $this->assertSame('○', $export->getCell('P13')->getValue());
        $this->assertSame('center', $export->getStyle('D13')->getAlignment()->getHorizontal());
        $this->assertSame('center', $export->getStyle('H13')->getAlignment()->getHorizontal());
        $this->assertSame(
            $export->getColumnDimension('K')->getWidth(),
            $export->getColumnDimension('L')->getWidth(),
        );
        $this->assertSame('Arial', $export->getStyle('K13')->getFont()->getName());
        $this->assertSame(14.0, $export->getStyle('K13')->getFont()->getSize());
        $this->assertSame(2027, $export->getCell('K10')->getValue());
        $this->assertContains('B10:B12', $export->getMergeCells());
        $this->assertSame('Date : '.now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y'), $export->getCell('W2')->getValue());
        $this->assertSame('Approved', $export->getCell('W3')->getValue());
        $this->assertSame(8.0, $export->getStyle('K12')->getFont()->getSize());

        $this->get(route('calibration.internal.pdf', ['year' => 2027]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_schedule_export_generates_a_formatted_workbook(): void
    {
        foreach (['TB-01', 'TB-02'] as $instrumentNumber) {
            CalibrationInstrument::create([
                'inst_no_new' => $instrumentNumber,
                'name' => 'Timbangan Digital '.$instrumentNumber,
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'internal',
            ]);
        }

        $response = $this->actingAs($this->userWithPermissions([
            'calibration-internal.view',
            'calibration.export',
        ]))
            ->get(route('calibration.internal.export', ['year' => 2027]))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $spreadsheet = $this->loadWorkbookFromDownload($response);
        $this->assertSame(['INTERNAL'], $spreadsheet->getSheetNames());
        $this->assertContains('B10:B12', $spreadsheet->getActiveSheet()->getMergeCells());
        $this->assertSame('TB-01', $spreadsheet->getActiveSheet()->getCell('C13')->getValue());
        $this->assertSame('TB-02', $spreadsheet->getActiveSheet()->getCell('C14')->getValue());
        $this->assertSame('B2:AJ20', $spreadsheet->getActiveSheet()->getPageSetup()->getPrintArea());
        $this->assertSame('AJ', $spreadsheet->getActiveSheet()->getHighestColumn());
        $this->assertTrue($spreadsheet->getActiveSheet()->getPageSetup()->getFitToPage());
        $this->assertSame(1, $spreadsheet->getActiveSheet()->getPageSetup()->getFitToWidth());
        $this->assertSame(0, $spreadsheet->getActiveSheet()->getPageSetup()->getFitToHeight());
        $this->assertTrue($spreadsheet->getActiveSheet()->getRowDimension(11)->getVisible());
        $this->assertTrue($spreadsheet->getActiveSheet()->getRowDimension(12)->getVisible());
        $this->assertTrue($spreadsheet->getActiveSheet()->getRowDimension(13)->getVisible());
        $this->assertTrue($spreadsheet->getActiveSheet()->getRowDimension(14)->getVisible());
        $this->assertSame('NOTE :', $spreadsheet->getActiveSheet()->getCell('B16')->getValue());
        $this->assertNull($spreadsheet->getActiveSheet()->getCell('B17')->getValue());
        $this->assertSame('left', $spreadsheet->getActiveSheet()->getStyle('B16')->getAlignment()->getHorizontal());
        $this->assertSame(
            \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
            $spreadsheet->getActiveSheet()->getStyle('B2')->getBorders()->getTop()->getBorderStyle(),
        );
    }

    public function test_schedule_export_applies_column_filters_and_handles_empty_results(): void
    {
        foreach ([
            ['TB-01', 'Timbangan Digital', 'QC AUTO'],
            ['TB-02', 'Timbangan Presisi', 'QC FLEX'],
        ] as [$number, $name, $department]) {
            CalibrationInstrument::create([
                'inst_no_new' => $number,
                'name' => $name,
                'department' => $department,
                'location' => 'Karawang 1',
                'calibration_type' => 'internal',
            ]);
        }

        $this->actingAs($this->userWithPermissions([
            'calibration-internal.view',
            'calibration.export',
        ]));
        $filtered = $this->get(route('calibration.internal.export', [
            'year' => 2027,
            'filters' => ['department' => ['QC FLEX']],
        ]))->assertOk();
        $sheet = $this->loadWorkbookFromDownload($filtered)->getActiveSheet();
        $this->assertSame(1, $sheet->getCell('B13')->getValue());
        $this->assertSame('TB-02', $sheet->getCell('C13')->getValue());
        $this->assertNull($sheet->getCell('C14')->getValue());

        $empty = $this->get(route('calibration.internal.export', [
            'year' => 2027,
            'search' => 'no matching instrument',
        ]))->assertOk();
        $emptySheet = $this->loadWorkbookFromDownload($empty)->getActiveSheet();
        $this->assertSame('Tidak ada data', $emptySheet->getCell('B13')->getValue());

        $this->get(route('calibration.internal.pdf', [
            'year' => 2027,
            'filters' => ['department' => ['QC FLEX']],
        ]))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_master_schedule_exports_dynamic_year_periods_and_configured_signers(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'MS-01',
            'name' => 'Master Gauge',
            'capacity' => 'F2',
            'department' => 'Lab Kalibrasi',
            'location' => 'Karawang 1',
            'calibration_type' => 'master',
            'interval_months' => 24,
            'last_calibrated_at' => '2024-03-01',
        ]);
        $instrument->records()->create([
            'calibrated_at' => '2024-03-01',
            'vendor' => 'PT STM',
            'certificate_no' => 'CERT-2024-01',
        ]);
        DB::table('app_settings')->updateOrInsert(
            ['key' => 'calibration_report'],
            ['value' => json_encode([
                'approved_by' => 'Signer Test',
                'checked_by' => 'Checker Test',
                'prepared_by' => 'Preparer Test',
                'lab_title' => 'LAB TEST',
            ])],
        );

        $response = $this->actingAs($this->userWithPermissions([
            'calibration-master-schedule.view',
            'calibration.export',
        ]))
            ->get(route('calibration.master-schedule.export', ['year' => 2027]))
            ->assertOk();
        $sheet = $this->loadWorkbookFromDownload($response)->getActiveSheet();
        $this->assertSame('MASTER KALIBRASI', $sheet->getTitle());
        $this->assertSame(2022, $sheet->getCell('H10')->getValue());
        $this->assertSame('MARET', $sheet->getCell('L11')->getValue());
        $this->assertSame('○', $sheet->getCell('M13')->getValue());
        $this->assertSame('○', $sheet->getCell('P13')->getValue());
        $this->assertSame('CERT-2024-01', $sheet->getCell('T13')->getValue());
        $this->assertSame('PT STM', $sheet->getCell('U13')->getValue());
        $this->assertSame('Signer Test', $sheet->getCell('P5')->getValue());
        $this->assertSame('LAB TEST', $sheet->getCell('B3')->getValue());

        $pdf = $this->get(route('calibration.master-schedule.pdf', ['year' => 2027]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('List alat ukur 2027.pdf', $pdf->headers->get('content-disposition'));
    }

    public function test_master_schedule_keeps_only_four_periods_per_year(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'MS-PERIODS',
            'name' => 'Master Gauge',
            'department' => 'Lab Kalibrasi',
            'location' => 'Karawang 1',
            'calibration_type' => 'master',
            'interval_months' => 24,
            'last_calibrated_at' => '2027-05-10',
        ]);
        foreach ([
            '2027-01-10',
            '2027-02-10',
            '2027-03-10',
            '2027-04-10',
            '2027-05-10',
        ] as $date) {
            $instrument->records()->create(['calibrated_at' => $date]);
        }

        $report = app(CalibrationMasterReport::class)->build(Request::create(
            '/calibration/master-schedule/export',
            'GET',
            ['year' => 2027],
        ));

        $this->assertSame([1, 2, 3, 4], $report['header']['year_blocks'][5]['months']);
        $this->assertSame([5], $report['omitted_period_months'][2027]);
    }

    public function test_internal_schedule_returns_every_certificate_for_the_selected_year(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'TB-02',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
        ]);
        $pdfRecord = $instrument->records()->create([
            'calibrated_at' => '2027-03-15',
            'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2027/first.pdf',
            'certificate_name' => 'first.pdf',
        ]);
        $imageRecord = $instrument->records()->create([
            'calibrated_at' => '2027-10-10',
            'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2027/second.jpg',
            'certificate_name' => 'second.jpg',
        ]);

        $response = $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
            ->getJson(route('calibration-internal.data', ['year' => 2027]))
            ->assertOk()
            ->assertJsonCount(2, 'rows.0.certificates')
            ->assertJsonPath('rows.0.certificates.0.record_id', $imageRecord->id)
            ->assertJsonPath('rows.0.certificates.0.type', 'image')
            ->assertJsonPath('rows.0.certificates.0.url', route('calibration.certificate.preview', $imageRecord))
            ->assertJsonPath('rows.0.certificates.1.record_id', $pdfRecord->id)
            ->assertJsonPath('rows.0.certificates.1.type', 'pdf')
            ->assertJsonPath('rows.0.certificates.1.url', route('calibration.certificate.preview', $pdfRecord));

        $this->assertArrayNotHasKey('name', $response->json('rows.0.certificates.0'));
        $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
            ->get(route('calibration-internal'))
            ->assertOk()
            ->assertSee('Preview Sertifikat')
            ->assertSee('kal-certificate-preview-panel');
    }

    public function test_internal_schedule_filters_multiple_columns_before_pagination(): void
    {
        $instruments = [];
        for ($number = 1; $number <= 11; $number++) {
            $instrument = CalibrationInstrument::create([
                'inst_no_new' => sprintf('TB-%02d', $number),
                'name' => 'Timbangan '.$number,
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'internal',
            ]);
            CalibrationPlan::create([
                'instrument_id' => $instrument->id,
                'plan_year' => 2027,
                'plan_month' => 1,
            ]);
            $instruments[] = $instrument;
        }

        $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
            ->getJson(route('calibration-internal.data', [
                'year' => 2027,
                'filters' => [
                    'inst_no_new' => ['TB-10', 'TB-11'],
                    'instrument' => [(string) $instruments[9]->id, (string) $instruments[10]->id],
                    'month_1' => ['plan', 'late'],
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('rows.0.inst_no_new', 'TB-10')
            ->assertJsonPath('rows.1.inst_no_new', 'TB-11')
            ->assertJsonPath('rows.1.months.0.plan_status', 'plan');
    }

    public function test_external_schedule_uses_the_interval_and_private_download_needs_view_permission(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'LM-01',
            'inst_no_new' => 'LM-01',
            'name' => 'Lux Meter',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'external',
            'interval_months' => 24,
            'first_plan_month' => 10,
            'last_calibrated_at' => '2024-10-30',
        ]);

        $next = app(CalibrationScheduleService::class)->nextExternalDate($instrument);
        $this->assertSame('2026-10-30', $next?->toDateString());

        Storage::fake('local');
        $path = 'calibration/certificates/'.$instrument->id.'/2024/'.fake()->uuid().'.pdf';
        Storage::disk('local')->put($path, '%PDF test');
        $record = $instrument->records()->create([
            'calibrated_at' => '2024-10-30',
            'certificate_path' => $path,
            'certificate_name' => 'calibration.pdf',
        ]);

        $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
            ->get(route('calibration.certificate', $record))
            ->assertOk();

        $preview = $this->get(route('calibration.certificate.preview', $record))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
    }

    public function test_external_schedule_keeps_the_plan_month_and_returns_year_certificates_for_preview(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));
        Storage::fake('local');

        try {
            $instrument = CalibrationInstrument::create([
                'inst_no_new' => 'LM-05',
                'name' => 'Pressure Gauge',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
                'last_calibrated_at' => '2026-06-05',
            ]);
            $instrument->records()->create(['calibrated_at' => '2025-01-10']);
            $marchPath = 'calibration/certificates/'.$instrument->id.'/2026/march.pdf';
            Storage::disk('local')->put($marchPath, '%PDF test');
            $marchRecord = $instrument->records()->create([
                'calibrated_at' => '2026-03-20',
                'certificate_path' => $marchPath,
                'certificate_name' => 'march.pdf',
            ]);
            $junePath = 'calibration/certificates/'.$instrument->id.'/2026/june.jpg';
            Storage::disk('local')->put($junePath, 'image test');
            $juneRecord = $instrument->records()->create([
                'calibrated_at' => '2026-06-05',
                'certificate_path' => $junePath,
                'certificate_name' => 'june.jpg',
            ]);
            $legacyInstrument = CalibrationInstrument::create([
                'inst_no_new' => 'LM-06',
                'name' => 'Thermometer',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
                'last_calibrated_at' => '2026-06-05',
            ]);
            $legacyInstrument->records()->create([
                'calibrated_at' => '2026-06-05',
                'certificate_legacy' => true,
            ]);

            $this->actingAs($this->userWithPermissions(['calibration-external.view']))
                ->getJson(route('calibration-external.data', ['year' => 2026]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.0.plan_status', 'plan')
                ->assertJsonPath('rows.0.months.0.status', 'plan')
                ->assertJsonPath('rows.0.months.2.status', 'done')
                ->assertJsonPath('rows.0.months.2.date', '20/03')
                ->assertJsonCount(2, 'rows.0.certificates')
                ->assertJsonPath('rows.0.certificates.0.record_id', $juneRecord->id)
                ->assertJsonPath('rows.0.certificates.0.type', 'image')
                ->assertJsonPath('rows.0.certificates.0.url', route('calibration.certificate.preview', $juneRecord))
                ->assertJsonPath('rows.0.certificates.1.record_id', $marchRecord->id)
                ->assertJsonPath('rows.0.certificates.1.type', 'pdf')
                ->assertJsonPath('rows.0.certificates.1.url', route('calibration.certificate.preview', $marchRecord))
                ->assertJsonPath('rows.0.certificate', 'available');

            $this->getJson(route('calibration-external.data', ['year' => 2026, 'search' => 'LM-06']))
                ->assertOk()
                ->assertJsonPath('rows.0.certificate', 'missing')
                ->assertJsonCount(0, 'rows.0.certificates')
                ->assertJsonPath('summary.certified', 1)
                ->assertJsonPath('summary.without_certificate', 1);

            $this->actingAs($this->userWithPermissions(['calibration-external.view']))
                ->get(route('calibration-external'))
                ->assertOk()
                ->assertSee('kal-certificate-preview-panel')
                ->assertSee('kal-certificate-preview-trigger');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_external_actual_marker_loads_and_updates_the_existing_record(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));

        try {
            $instrument = CalibrationInstrument::create([
                'inst_no_new' => 'LM-04',
                'name' => 'Pressure Gauge',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
                'last_calibrated_at' => '2026-02-05',
            ]);
            $record = $instrument->records()->create([
                'calibrated_at' => '2026-02-05',
                'vendor' => 'Vendor Lama',
                'certificate_no' => 'CERT-OLD',
                'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2026/old.pdf',
                'certificate_name' => 'old.pdf',
                'notes' => 'Catatan lama',
            ]);
            $this->actingAs($this->userWithPermissions([
                'calibration-external.view',
                'calibration-external.record',
            ]))
                ->getJson(route('calibration-external.data', ['year' => 2026]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.1.status', 'done')
                ->assertJsonPath('rows.0.months.1.record.id', $record->id)
                ->assertJsonPath('rows.0.months.1.record.vendor', 'Vendor Lama');

            $this->postJson(route('calibration-external.record.store', $instrument), [
                'record_id' => $record->id,
                'calibrated_at' => '2026-03-20',
                'vendor' => 'Vendor Baru',
                'certificate_no' => 'CERT-NEW',
                'notes' => 'Catatan baru',
            ])
                ->assertOk()
                ->assertJsonPath('record.id', $record->id);

            $this->assertDatabaseCount('calibration_records', 1);
            $this->assertDatabaseHas('calibration_records', [
                'id' => $record->id,
                'vendor' => 'Vendor Baru',
                'certificate_no' => 'CERT-NEW',
                'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2026/old.pdf',
                'notes' => 'Catatan baru',
            ]);
            $this->assertSame('2026-03-20', $record->refresh()->calibrated_at->toDateString());
            $this->assertSame('2026-03-20', $instrument->refresh()->last_calibrated_at->toDateString());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_external_schedule_returns_year_matrix_and_unfiltered_month_plan_counts(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));

        try {
            $completed = CalibrationInstrument::create([
                'inst_no_new' => 'LM-01',
                'name' => 'Lux Meter',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
                'last_calibrated_at' => '2026-02-05',
            ]);
            $completed->records()->create(['calibrated_at' => '2026-02-05']);

            CalibrationInstrument::create([
                'inst_no_new' => 'LM-02',
                'name' => 'Thermometer',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
                'last_calibrated_at' => '2025-03-10',
            ]);

            CalibrationInstrument::create([
                'inst_no_new' => 'LM-03',
                'name' => 'Gauge',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
            ]);

            $this->actingAs($this->userWithPermissions(['calibration-external.view', 'calibration.export']))
                ->getJson(route('calibration-external.data', [
                    'year' => 2026,
                    'search' => 'LM-01',
                ]))
                ->assertOk()
                ->assertJsonPath('pagination.total', 1)
                ->assertJsonPath('rows.0.months.1.status', 'done')
                ->assertJsonPath('rows.0.months.1.date', '05/02')
                ->assertJsonPath('months.1.plans', 0)
                ->assertJsonPath('months.2.plans', 1);

            $this->getJson(route('calibration-external.data', [
                'year' => 2026,
                'filters' => [
                    'inst_no_new' => ['LM-01', 'LM-03'],
                    'month_2' => ['done', 'empty'],
                ],
            ]))
                ->assertOk()
                ->assertJsonPath('pagination.total', 2)
                ->assertJsonPath('rows.0.inst_no_new', 'LM-01')
                ->assertJsonPath('rows.1.inst_no_new', 'LM-03');

            $this->getJson(route('calibration-external.data', ['year' => 2027, 'search' => 'LM-01']))
                ->assertOk()
                ->assertJsonPath('rows.0.months.1.status', 'plan')
                ->assertJsonPath('rows.0.months.1.plan_date', '2027-02-05')
                ->assertJsonPath('months.1.plans', 1);

            $export2026 = $this->get(route('calibration.external.export', ['year' => 2026, 'search' => 'LM-01']))
                ->assertOk();
            $sheet2026 = $this->loadWorkbookFromDownload($export2026)->getSheetByName('EXTERNAL');
            $this->assertSame('LM-01', $sheet2026->getCell('C13')->getValue());
            $this->assertSame('○', $sheet2026->getCell('N13')->getValue());
            $this->assertSame('○', $sheet2026->getCell('J13')->getValue());
            $this->assertSame('○', $sheet2026->getCell('AI13')->getValue());
            $this->assertSame('B2:AK19', $sheet2026->getPageSetup()->getPrintArea());
            $this->assertSame('AK', $sheet2026->getHighestColumn());
            $this->assertTrue($sheet2026->getRowDimension(13)->getVisible());
            $this->assertTrue($sheet2026->getRowDimension(11)->getVisible());
            $this->assertTrue($sheet2026->getRowDimension(12)->getVisible());

            $export2027 = $this->get(route('calibration.external.export', ['year' => 2027, 'search' => 'LM-01']))
                ->assertOk();
            $sheet2027 = $this->loadWorkbookFromDownload($export2027)->getSheetByName('EXTERNAL');
            $this->assertSame('○', $sheet2027->getCell('M13')->getValue());
            $this->assertSame(2027, $sheet2027->getCell('K10')->getValue());

            $this->get(route('calibration.external.pdf', ['year' => 2027, 'search' => 'LM-01']))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_excel_import_is_repeatable_and_marks_legacy_certificates(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'calibration-').'.xlsx';
        $workbook = new Spreadsheet;
        $internal = $workbook->getActiveSheet();
        $internal->setTitle('INTERNAL');
        $internal->setCellValue('B6', 'SCHEDULE INTERNAL KALIBRASI TAHUN 2027');
        $internal->fromArray(['TB-08', 'TB-01', 'TIMBANGAN DIGITAL', 'AND', '200 gr', 'QC  AUTO', 'KARAWANG  1'], null, 'C13');
        $internal->setCellValue('N13', 'o');
        $internal->setCellValue('Z13', 'o');
        $external = $workbook->createSheet();
        $external->setTitle('EXTERNAL');
        $external->fromArray(['LM-01', 'LM-01', 'LUX METER', 'KRISBOW', '60 lx', 'QC  AUTO', 'KARAWANG 1'], null, 'C13');
        $external->setCellValue('K13', '06 Okt 26');
        $external->setCellValue('AO13', 'ADA');
        $workbook->createSheet()->setTitle('MASTER KALIBRASI');
        $workbook->createSheet()->setTitle('summary external');
        (new Xlsx($workbook))->save($path);

        try {
            $importer = app(CalibrationImportService::class);
            $first = $importer->importWorkbook($path);
            $second = $importer->importWorkbook($path);

            $this->assertSame(1, $first['internal']);
            $this->assertSame(2, $first['plans']);
            $this->assertSame(1, $first['external']);
            $this->assertSame(1, $first['records']);
            $this->assertSame(0, $second['created']);
            $this->assertSame(0, $second['plans']);
            $this->assertSame(0, $second['records']);
            $this->assertTrue(CalibrationRecord::where('certificate_legacy', true)
                ->whereDate('calibrated_at', '2026-10-06')
                ->exists());
        } finally {
            @unlink($path);
        }
    }

    public function test_calibration_import_endpoint_previews_then_imports_internal_and_external_sheets(): void
    {
        $workbook = new Spreadsheet;
        $internal = $workbook->getActiveSheet();
        $internal->setTitle('INTERNAL');
        $internal->setCellValue('B6', 'SCHEDULE INTERNAL KALIBRASI TAHUN 2027');
        $internal->fromArray(['TB-08', 'TB-01', 'TIMBANGAN DIGITAL', 'AND', '200 gr', 'QC AUTO', 'KARAWANG 1'], null, 'C13');
        $internal->setCellValue('N13', 'o');

        $external = $workbook->createSheet();
        $external->setTitle('EXTERNAL');
        $external->fromArray(['LM-01', 'LM-01', 'LUX METER', 'KRISBOW', '60 lx', 'QC AUTO', 'TANGERANG'], null, 'C13');
        $external->setCellValue('K13', '06 Okt 26');

        $tempPath = tempnam(sys_get_temp_dir(), 'calibration-import-');
        $path = $tempPath.'.xlsx';
        try {
            (new Xlsx($workbook))->save($path);
            $contents = file_get_contents($path);
        } finally {
            @unlink($tempPath);
            @unlink($path);
        }

        $user = $this->userWithPermissions([
            'calibration-master.view',
            'calibration-master.create',
            'calibration-master.edit',
        ]);

        try {
            $this->actingAs($user)
                ->get(route('calibration-master'))
                ->assertOk()
                ->assertSee('Import Excel')
                ->assertSee('data-calibration-import-file', false);

            $this->post(route('calibration-master.import'), [
                'file' => UploadedFile::fake()->createWithContent('list-alat.xlsx', $contents),
                'dry_run' => '1',
            ], ['Accept' => 'application/json'])
                ->assertOk()
                ->assertJsonPath('internal', 1)
                ->assertJsonPath('external', 1)
                ->assertJsonPath('plans', 1)
                ->assertJsonPath('records', 1)
                ->assertJsonPath('created', 2);

            $this->assertDatabaseCount('calibration_instruments', 0);
            $this->assertDatabaseCount('calibration_plans', 0);
            $this->assertDatabaseCount('calibration_records', 0);

            $this->post(route('calibration-master.import'), [
                'file' => UploadedFile::fake()->createWithContent('list-alat.xlsx', $contents),
                'dry_run' => '0',
            ], ['Accept' => 'application/json'])
                ->assertOk()
                ->assertJsonPath('created', 2);

            $this->assertDatabaseCount('calibration_instruments', 2);
            $this->assertDatabaseCount('calibration_plans', 1);
            $this->assertDatabaseCount('calibration_records', 1);
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function loadWorkbookFromDownload(TestResponse $response): Spreadsheet
    {
        $baseResponse = $response->baseResponse;
        if (! ($baseResponse instanceof BinaryFileResponse)) {
            throw new \LogicException('Expected an Excel download response.');
        }

        $path = $baseResponse->getFile()->getPathname();
        $spreadsheet = IOFactory::load($path);
        if (is_file($path)) {
            unlink($path);
        }

        return $spreadsheet;
    }

    private function userWithPermissions(array $names): User
    {
        $permissions = collect($names)->map(fn (string $name) => Permission::findOrCreate($name, 'web'));
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }
}
